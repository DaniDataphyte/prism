<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReviewService
{
    public function additionalIncident(Entry $source, User $user): Entry
    {
        abort_unless($source->project->slug === 'security-observatory' && $user->allowsProject($source->project, 'review'), 403);

        return DB::transaction(function () use ($source, $user) {
            $entry = Entry::create($source->only(['project_id', 'source_id', 'collection_run_id', 'source_url', 'content_hash', 'config_version', 'article_published_at', 'collected_at', 'raw_payload']) + [
                'title' => $source->raw_payload['title'],
                'url_hash' => hash('sha256', (string) Str::uuid()),
                'working_payload' => $source->raw_payload,
            ]);
            $entry->events()->create(['action' => 'incident_split', 'user_id' => $user->id, 'snapshot' => ['from_entry_id' => $source->id]]);

            return $entry;
        });
    }

    public function act(Entry $entry, User $user, int $version, string $action, array $payload = [], ?string $notes = null): Entry
    {
        abort_unless($user->allowsProject($entry->project, in_array($action, ['approved', 'withdrawn'], true) ? 'publish' : 'review'), 403);
        abort_unless(in_array($action, ['saved', 'approved', 'rejected', 'withdrawn'], true), 422);

        return DB::transaction(function () use ($entry, $user, $version, $action, $payload, $notes) {
            $current = Entry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($current->lock_version !== $version) {
                throw ValidationException::withMessages(['data.working_payload.title' => 'This entry changed in another session. Reload before continuing.']);
            }
            if ($action === 'saved') {
                $payload = $this->validatePayload($current, array_replace($current->working_payload, $payload), false);
                $current->working_payload = $payload;
                $current->title = $payload['title'];
                $current->status = 'pending';
            }
            if ($action === 'approved') {
                $approved = $this->validatePayload($current, $current->working_payload, true);
                $approved['source_url'] = $current->source_url;
                $approved['outlet'] = $current->source->name;
                $current->published_payload = $approved;
                $current->published_at = now();
                $current->status = 'approved';
            }
            if ($action === 'rejected') {
                if (! trim($notes ?? '')) {
                    throw ValidationException::withMessages(['notes' => 'Give a reason for rejecting this entry.']);
                }
                $current->status = 'rejected';
            }
            if ($action === 'withdrawn') {
                $current->status = 'pending';
                $current->published_payload = null;
                $current->published_at = null;
            }
            if ($action === 'saved' || $notes !== null) {
                $current->review_notes = $notes;
            }
            $current->reviewed_by = $user->id;
            $current->reviewed_at = now();
            $current->lock_version++;
            $current->save();
            $current->events()->create(['user_id' => $user->id, 'action' => $action, 'snapshot' => ['working' => $current->working_payload, 'published' => $current->published_payload], 'notes' => $notes]);

            return $current;
        });
    }

    private function validatePayload(Entry $entry, array $payload, bool $publish): array
    {
        return app(ProjectFields::class)->validate($entry->project, $payload, $publish);
    }
}
