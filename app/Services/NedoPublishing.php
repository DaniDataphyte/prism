<?php

namespace App\Services;

use App\Models\NedoPost;
use App\Models\NedoSubmission;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NedoPublishing
{
    private function authorize(Project $project, User $user, string $permission): void
    {
        abort_unless($project->slug === 'nedo-election-updates' && $user->allowsProject($project, $permission), 403);
    }

    public function draft(Project $project, User $user, array $ids, ?array $evidenceKeys = null): NedoPost
    {
        $this->authorize($project, $user, 'review');
        $ids = array_values(array_unique($ids));
        $records = NedoSubmission::where('project_id', $project->id)->whereKey($ids)->orderBy('id')->get();
        if (! $ids || $records->count() !== count($ids) || $records->pluck('cycle_id')->unique()->count() !== 1) {
            throw ValidationException::withMessages(['submissions' => 'Choose submissions from one cycle in this workspace.']);
        }

        if ($evidenceKeys !== null) {
            $facts = app(NedoEvidence::class)->resolve($project, $records->first()->cycle_id, $evidenceKeys);
            $sourceIds = array_unique(array_map('intval', array_keys($facts)));
            if (array_diff($ids, $sourceIds) || array_diff($sourceIds, $ids)) {
                throw ValidationException::withMessages(['selected' => 'Review your selected evidence.']);
            }
            NedoEvidence::ensureAvailable($evidenceKeys);
        }

        return NedoPost::create(['project_id' => $project->id, 'author_id' => $user->id, 'evidence_keys' => $evidenceKeys, 'submission_ids' => $records->modelKeys(), 'category' => $records->first()->category, 'location' => mb_substr((string) $records->first()->location, 0, 120)]);
    }

    public function save(Project $project, User $user, NedoPost $post, int $version, array $data): void
    {
        $this->authorize($project, $user, 'review');
        abort_unless((int) $post->project_id === (int) $project->id, 403);
        if (($data['format'] ?? null) === 'card' && blank($data['alt_text'] ?? null)) {
            $data['alt_text'] = $data['headline'] ?? null;
        }
        $fields = Validator::make($data, ['headline' => 'required|string|max:180', 'caption' => 'required|string|max:12000', 'category' => ['required', Rule::in(array_keys(NedoPost::CATEGORIES))], 'format' => 'required|in:text,card', 'alt_text' => 'nullable|required_if:format,card|string|max:1000', 'location' => 'nullable|string|max:120', 'time_label' => 'nullable|string|max:80'])->validate();
        $fields['card_summary'] = null;
        if ($post->hasMultipleEvidence()) {
            $fields['card_summary'] = Validator::make($data, ['card_summary' => ($fields['format'] === 'card' ? 'required' : 'nullable').'|string|max:2000'])->validate()['card_summary'] ?? null;
        }
        $fields['card_png'] = null;
        if ($fields['format'] === 'card') {
            $id = $data['photo_id'] ?? $post->photo_id;
            if (! is_string($id) || strlen($id) !== 64) {
                throw ValidationException::withMessages(['photo_id' => 'Select an evidence image for the card.']);
            }
            $photo = $post->photo_id === $id && $post->photo_jpeg ? base64_decode($post->photo_jpeg, true) : null;
            if (! $photo) {
                $records = NedoSubmission::where('project_id', $project->id)->whereKey($post->submission_ids)->get();
                $photos = app(NedoCardPhotos::class);
                $choices = $photos->choices($records, $post->evidence_keys);
                if (! isset($choices[$id])) {
                    throw ValidationException::withMessages(['photo_id' => 'Select an image attached to this post’s evidence.']);
                }
                $photo = $photos->fetch($choices[$id]['url']);
                $fields['photo_id'] = $id;
                $fields['photo_jpeg'] = base64_encode($photo);
            }
            $fields['card_png'] = base64_encode(app(NedoCard::class)->png($fields, $photo));
        } else {
            $fields['alt_text'] = $fields['photo_id'] = $fields['photo_jpeg'] = null;
        }
        $fields += array_intersect_key($post->getDirty(), array_flip(['submission_ids', 'evidence_keys']));
        $updated = NedoPost::whereKey($post)->where('project_id', $project->id)->whereNull('published_at')->where('revision', $version)->update($fields + ['revision' => $version + 1]);
        if (! $updated) {
            throw ValidationException::withMessages(['headline' => 'This draft changed. Reopen it to review the saved version.']);
        }
    }

    public function publish(Project $project, User $user, NedoPost $post, int $version, array $channelIds): void
    {
        $this->authorize($project, $user, 'publish');
        $channels = $channelIds ? app(NedoBuffer::class)->channels() : [];
        if (array_diff($channelIds, array_keys($channels))) {
            throw ValidationException::withMessages(['channels' => 'Choose connected channels permitted for this account.']);
        }
        DB::transaction(function () use ($project, $post, $user, $version, $channels, $channelIds) {
            $row = NedoPost::where('project_id', $project->id)->lockForUpdate()->findOrFail($post->id);
            if ($row->published_at) {
                return;
            }
            if ($row->revision !== $version || blank($row->headline) || blank($row->caption) || ($row->format === 'card' && ! $row->card_png)) {
                throw ValidationException::withMessages(['channels' => 'Save the draft and preview the current version before publishing.']);
            }
            $keys = $row->evidence_keys ?? [];
            sort($keys, SORT_STRING);
            if ($keys) {
                $claims = array_map(fn ($key) => ['evidence_key' => $key, 'post_id' => $row->id], $keys);
                if (DB::table('nedo_published_evidence')->insertOrIgnore($claims) !== count($keys)) {
                    throw ValidationException::withMessages(['channels' => 'Another post has already published selected evidence. Start a new draft with unused responses.']);
                }
            }
            $row->update(['published_at' => now(), 'published_by' => $user->id]);
            foreach (array_unique($channelIds) as $id) {
                $row->deliveries()->create(['channel_id' => $id, 'channel_name' => $channels[$id]]);
            }
        });
    }
}
