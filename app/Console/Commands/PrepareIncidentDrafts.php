<?php

namespace App\Console\Commands;

use App\Models\Entry;
use App\Models\Project;
use App\Services\IncidentAssessment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrepareIncidentDrafts extends Command
{
    protected $signature = 'prism:prepare-incident-drafts {--recheck-casualties} {--dry-run}';

    protected $description = 'Prepare missing review suggestions on pending Security Observatory entries';

    public function handle(IncidentAssessment $assessment): int
    {
        $project = Project::where('slug', 'security-observatory')->firstOrFail();
        $pending = $project->entries()->where('status', 'pending')->whereDoesntHave('events', fn ($query) => $query->where('action', 'incident_split'));
        if ($this->option('recheck-casualties')) {
            $legacySplits = $project->entries()->whereHas('events', fn ($q) => $q->where('action', 'incident_split'))->whereNull('incident_assessment->split_from')->pluck('id');
            foreach ($legacySplits as $id) {
                $this->warn("Review existing split entry {$id} against its source passage.");
            }
        }
        $count = 0;
        foreach ((clone $pending)->lazyById() as $candidate) {
            $count += DB::transaction(function () use ($pending, $candidate, $assessment) {
                $entry = (clone $pending)->whereKey($candidate->id)->lockForUpdate()->first();
                if (! $entry) {
                    return 0;
                }
                if ($this->option('recheck-casualties')) {
                    return $this->recheckCasualties($entry, $assessment);
                }
                $previous = $entry->incident_assessment;
                if (($previous['scope'] ?? null) === 'Aggregate report') {
                    return 0;
                }
                $assessment->apply($entry);
                if ($previous !== null && $entry->incident_assessment['scope'] !== 'Aggregate report') {
                    return 0;
                }
                $entry->lock_version++;
                if (! $this->option('dry-run')) {
                    $entry->save();
                }

                return 1;
            });
        }
        $this->info(($this->option('dry-run') ? 'Would update ' : 'Updated ').$count.' pending entries.');

        return self::SUCCESS;
    }

    private function recheckCasualties(Entry $entry, IncidentAssessment $assessment): int
    {
        $previous = $entry->incident_assessment;
        if (! $previous || $entry->reviewed_by || $entry->published_payload !== null || $entry->events()->whereNotNull('user_id')->exists()) {
            return 0;
        }
        $probe = clone $entry;
        $assessment->apply($probe);
        $working = $entry->working_payload;
        $removed = [];
        foreach (['fatalities', 'injuries'] as $field) {
            $old = $previous['suggestions'][$field] ?? null;
            if ($old !== null && ($working[$field] ?? null) === $old && ! isset($probe->incident_assessment['suggestions'][$field])) {
                $removed[$field] = $old;
                unset($working[$field], $previous['suggestions'][$field], $previous['evidence'][$field]);
            }
        }
        if (! $removed) {
            return 0;
        }
        $this->line("Entry {$entry->id}: ".implode(', ', array_keys($removed)));
        if (! $this->option('dry-run')) {
            $entry->update(['working_payload' => $working, 'incident_assessment' => $previous, 'lock_version' => $entry->lock_version + 1]);
            $entry->events()->create(['action' => 'casualty_suggestions_corrected', 'snapshot' => ['removed' => $removed]]);
        }

        return 1;
    }
}
