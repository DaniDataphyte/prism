<?php

namespace App\Console\Commands;

use App\Services\DefinitionValidator;
use App\Services\ProjectRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncProjects extends Command
{
    protected $signature = 'prism:sync-projects {--path= : Directory of project JSON definitions}';

    protected $description = 'Import project JSON definitions into MySQL, preserving editorial data and operational controls';

    public function handle(ProjectRegistry $registry, DefinitionValidator $validator): int
    {
        $files = glob(rtrim($this->option('path') ?: base_path('projects'), '/').'/*.json');
        if (! $files) {
            $this->error('No project definitions found.');

            return self::FAILURE;
        }
        try {
            $definitions = [];
            foreach ($files as $file) {
                $definition = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($definition)) {
                    throw new \RuntimeException('Definition must be a JSON object: '.basename($file));
                }
                $validator->validate($definition);
                if (isset($definitions[$definition['slug']])) {
                    throw new \RuntimeException('Duplicate project slug: '.$definition['slug']);
                }
                $definitions[$definition['slug']] = $definition;
            }
            // Validate every file before applying any; a bad deployment cannot partially import projects.
            DB::transaction(function () use ($definitions, $registry) {
                foreach ($definitions as $definition) {
                    $project = $registry->sync($definition);
                    $this->info($project->name.' — '.substr($project->config_version, 0, 12));
                }
            });

            return self::SUCCESS;
        } catch (\Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}
