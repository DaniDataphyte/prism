<?php

namespace App\Console\Commands;

use App\Models\NedoSubmission;
use App\Models\Project;
use App\Services\NedoImport;
use Illuminate\Console\Command;

class ImportNedo extends Command
{
    protected $signature = 'prism:import-nedo {--due : Run only when scheduled and due}';

    protected $description = 'Import immutable NEDO updates and incidents for the configured reporting cycle';

    public function handle(NedoImport $import): int
    {
        $project = Project::whereSlug(NedoSubmission::PROJECT)->first();
        if (! $project) {
            return $this->option('due') ? self::SUCCESS : self::FAILURE;
        }
        $counts = $import->collect($project, (bool) $this->option('due'));
        if ($counts) {
            $this->info("Imported {$counts['update']} updates and {$counts['incident']} incidents; {$counts['existing']} already present.");
        } elseif (! $this->option('due')) {
            $this->error('Select a reporting cycle in the NEDO inbox.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
