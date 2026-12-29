<?php

namespace App\Services;

use App\Models\NedoImportSetting;
use App\Models\NedoSubmission;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class NedoImport
{
    public function __construct(private NedoPartner $partner) {}

    public function configure(Project $project, User $actor, array $data): NedoImportSetting
    {
        abort_unless($project->slug === NedoSubmission::PROJECT && $actor->canCertifySources() && $actor->canAccessTenant($project), 403);
        $data = validator($data, [
            'cycle_id' => 'required|integer|min:1', 'election_id' => 'nullable|integer|min:1',
            'interval_minutes' => 'required|integer|min:5|max:10080', 'scheduled' => 'required|boolean',
        ])->validate();
        $cycle = collect($this->partner->records('cycles'))->firstWhere('id', $data['cycle_id']);
        if (! $cycle) {
            throw ValidationException::withMessages(['cycle_id' => 'Select an accessible reporting cycle.']);
        }
        $election = null;
        if (filled($data['election_id'] ?? null)) {
            $election = collect($this->partner->records('elections', ['election_cycle_id' => $cycle['id']]))->firstWhere('id', $data['election_id']);
            if (! $election || ! in_array($cycle['id'], $election['election_cycle_ids'] ?? [])) {
                throw ValidationException::withMessages(['election_id' => 'Select an election linked to this reporting cycle.']);
            }
        }

        return DB::transaction(function () use ($project, $cycle, $election, $data) {
            $setting = NedoImportSetting::where('project_id', $project->id)->lockForUpdate()->firstOrNew();
            if ((int) $setting->cycle_id !== (int) $cycle['id']) {
                $setting->fill(['last_counts' => null, 'last_error' => null, 'last_success_at' => null]);
            }
            $setting->fill(['project_id' => $project->id, 'cycle_id' => $cycle['id'], 'cycle_name' => $cycle['name'],
                'election_id' => $election['id'] ?? null, 'election_name' => $election['name'] ?? null,
                'interval_minutes' => $data['interval_minutes'], 'scheduled' => $data['scheduled'], 'next_run_at' => now()])->save();

            return $setting;
        });
    }

    public function collect(Project $project, bool $dueOnly = false): ?array
    {
        abort_unless($project->slug === NedoSubmission::PROJECT, 422);
        $lock = Cache::lock('nedo:import:'.$project->id, 3600);
        if (! $lock->get()) {
            throw new RuntimeException('A NEDO import is already running.');
        }

        try {
            $setting = NedoImportSetting::where('project_id', $project->id)->first();
            if (! $setting || ($dueOnly && (! $setting->scheduled || $setting->next_run_at?->isFuture()))) {
                return null;
            }
            $scope = NedoImportSetting::whereKey($setting)->where('cycle_id', $setting->cycle_id);
            $next = now()->addMinutes($setting->interval_minutes);
            $counts = ['update' => 0, 'incident' => 0, 'existing' => 0];
            try {
                foreach (['updates' => 'update', 'incidents' => 'incident'] as $resource => $kind) {
                    foreach ($this->partner->records($resource, ['election_cycle_id' => $setting->cycle_id]) as $item) {
                        if ((int) ($item['election_cycle_id'] ?? 0) !== (int) $setting->cycle_id) {
                            throw new RuntimeException('NEDO returned data outside the selected reporting cycle.');
                        }
                        $new = $this->store($project, $kind, $item);
                        $counts[$new ? $kind : 'existing']++;
                    }
                }
            } catch (\Throwable $error) {
                $message = $error::class === RuntimeException::class ? $error->getMessage() : 'Could not validate or save the NEDO submission.';
                $scope->update(['last_error' => $message, 'last_counts' => json_encode($counts), 'next_run_at' => $next]);
                throw new RuntimeException($message);
            }
            $scope->update(['last_success_at' => now(), 'last_error' => null, 'last_counts' => json_encode($counts), 'next_run_at' => $next]);

            return $counts;
        } finally {
            $lock->release();
        }
    }

    private function store(Project $project, string $kind, array $item): bool
    {
        $category = $kind === 'incident' ? 'incident' : ($item['type'] ?? null);
        if (blank($item['id'] ?? null) || ! isset(NedoSubmission::CATEGORIES[$category])) {
            throw new RuntimeException('NEDO returned a submission without a supported category or identifier.');
        }
        $details = $item['incidence_details'] ?? [];
        $summary = $kind === 'incident' ? ($details['description'] ?? $details['type_label'] ?? '') : data_get($item, 'questionnaire.title');
        $location = collect(Arr::only($item['location'] ?? [], ['state', 'lga', 'registration_area']))->map(fn ($v) => is_array($v) ? ($v['name'] ?? null) : $v)->filter()->implode(' · ');
        // Keep evidence in the private inbox. Contributor identity and contact information are unnecessary for drafting.
        $payload = Arr::only($item, ['type', 'phase', 'phase_label', 'source', 'location', 'incidence_details', 'questionnaire', 'answers', 'received_at', 'submitted_at']);
        $submission = NedoSubmission::firstOrCreate(['project_id' => $project->id, 'kind' => $kind, 'remote_id' => (string) $item['id']], [
            'cycle_id' => $item['election_cycle_id'], 'category' => $category, 'summary' => Str::limit(trim((string) $summary) ?: NedoSubmission::CATEGORIES[$category].' #'.$item['id'], 250),
            'submitted_at' => filled($item['submitted_at'] ?? null) ? Carbon::parse($item['submitted_at'])->utc() : null, 'location' => Str::limit($location, 250), 'payload' => $payload,
        ]);

        return $submission->wasRecentlyCreated;
    }
}
