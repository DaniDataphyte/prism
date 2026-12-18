<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\IncidentAssessment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrepareIncidentDrafts extends Command
{
    protected $signature = 'prism:prepare-incident-drafts';

    protected $description = 'Prepare missing review suggestions on pending Security Observatory entries';

    public function handle(IncidentAssessment $assessment): int
    {
        $project = Project::where('slug', 'security-observatory')->firstOrFail();
        $pending = $project->entries()->where('status', 'pending');
        $count = 0;
        foreach ((clone $pending)->lazyById() as $candidate) {
            $count += DB::transaction(function () use ($pending, $candidate, $assessment) {
                $entry = (clone $pending)->whereKey($candidate->id)->lockForUpdate()->first();
                if (! $entry) {
                    return 0;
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
                $entry->save();

                return 1;
            });
        }
        $this->info("Prepared {$count} pending entries.");

        return self::SUCCESS;
    }
}
