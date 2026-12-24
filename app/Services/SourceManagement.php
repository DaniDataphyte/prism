<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Source;
use App\Models\SourceRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SourceManagement
{
    private function authorize(Project $project, User $user, ?Source $source = null): void
    {
        abort_unless($user->allowsProject($project, 'sources'), 403);
        if ($source) {
            abort_unless($source->project_id === $project->id, 404);
        }
    }

    public function saveDetails(Project $project, Source $source, User $user, array $data): void
    {
        $this->authorize($project, $user, $source);
        $data = Validator::make($data, ['name' => 'required|string|max:255', 'editor_notes' => 'nullable|string|max:5000'])->validate();
        DB::transaction(function () use ($source, $user, $data) {
            $source = Source::whereKey($source->id)->lockForUpdate()->firstOrFail();
            $before = ['name' => $source->name, 'editor_notes' => $source->editor_notes];
            $source->update(['editor_name' => $data['name'] === $source->getRawOriginal('name') ? null : $data['name'], 'editor_notes' => $data['editor_notes'] ?? null]);
            $source->events()->create(['user_id' => $user->id, 'action' => 'details_updated', 'snapshot' => ['before' => $before, 'after' => ['name' => $source->name, 'editor_notes' => $source->editor_notes]]]);
        });
    }

    public function review(Project $project, Source $source, User $user, array $data): ?SourceRequest
    {
        $this->authorize($project, $user, $source);
        Validator::make($data, ['website_url' => 'sometimes|required|url:https|max:2048', 'feed_url' => 'nullable|url:https|max:2048'])->validate();

        return DB::transaction(function () use ($project, $source, $user, $data) {
            $source = Source::whereKey($source->id)->lockForUpdate()->firstOrFail();
            $this->saveDetails($project, $source, $user, $data);
            $source->refresh();
            $website = $data['website_url'] ?? $source->url;
            $websiteChange = $website !== $source->url ? $website : null;
            $feed = ($data['feed_url'] ?? null) ?: null;
            $feedChange = $feed !== ($source->configuration['feed_url'] ?? null) ? $feed : null;
            if ($websiteChange === null && $feedChange === null) {
                return null;
            }

            $existing = SourceRequest::where('project_id', $project->id)
                ->where('source_id', $source->id)->where('kind', 'correction')
                ->where('status', 'pending')->where('feed_url', $feedChange)
                ->where('proposed_url', $websiteChange)->first();

            return $existing ?? $this->request($project, $user, 'correction', [
                'proposed_url' => $websiteChange,
                'feed_url' => $feedChange,
                'notes' => ($data['editor_notes'] ?? null) ?: 'Source URL corrected in the source review dialog.',
            ], $source);
        });
    }

    public function pause(Project $project, Source $source, User $user, bool $pause = true): void
    {
        $this->authorize($project, $user, $source);
        DB::transaction(function () use ($source, $user, $pause) {
            $source = Source::whereKey($source->id)->lockForUpdate()->firstOrFail();
            abort_if(! $pause && ! $source->is_enabled, 422, 'The developer must test and enable this source first.');
            $source->update(['paused_by_editor' => $pause]);
            $source->events()->create(['user_id' => $user->id, 'action' => $pause ? 'paused' : 'resumed', 'snapshot' => ['is_enabled' => $source->is_enabled, 'paused_by_editor' => $pause]]);
        });
    }

    public function request(Project $project, User $user, string $kind, array $data, ?Source $source = null): SourceRequest
    {
        if ($kind === 'issue' && $user->allowsProject($project, 'report')) {
            abort_unless($source && $source->project_id === $project->id, 404);
        } else {
            $this->authorize($project, $user, $source);
        }
        abort_unless(in_array($kind, ['addition', 'correction', 'issue'], true), 422);
        abort_unless($kind === 'addition' ? $source === null : $source !== null, 422);
        $validated = Validator::make($data, [
            'name' => ($kind === 'addition' ? 'required' : 'nullable').'|string|max:255',
            'proposed_url' => ($kind === 'addition' ? 'required' : 'nullable').'|url:https|max:2048',
            'feed_url' => 'nullable|url:https|max:2048',
            'notes' => 'required|string|max:5000',
        ])->validate();
        if ($kind === 'correction') {
            Validator::make($validated, ['proposed_url' => 'required_without:feed_url', 'feed_url' => 'required_without:proposed_url'])->validate();
        }

        return SourceRequest::create([
            'project_id' => $project->id, 'source_id' => $source?->id, 'user_id' => $user->id, 'kind' => $kind,
            'name' => $source?->name ?? $validated['name'], 'proposed_url' => $validated['proposed_url'] ?? null, 'feed_url' => $validated['feed_url'] ?? null, 'notes' => $validated['notes'],
        ]);
    }
}
