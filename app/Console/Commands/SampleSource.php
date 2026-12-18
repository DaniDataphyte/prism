<?php

namespace App\Console\Commands;

use App\Models\CollectionRun;
use App\Models\Project;
use App\Services\EntryIngestor;
use App\Services\ScraperRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SampleSource extends Command
{
    protected $signature = 'prism:sample {project} {source}';

    protected $description = 'Import up to three sample articles for editorial review without activating scheduled collection';

    public function handle(ScraperRunner $runner, EntryIngestor $ingestor): int
    {
        $project = Project::where('slug', $this->argument('project'))->firstOrFail();
        $source = $project->sources()->where('slug', $this->argument('source'))->firstOrFail();
        $source->configuration = array_replace($source->configuration, ['limit' => 3]);
        $run = CollectionRun::create(['project_id' => $project->id, 'source_id' => $source->id, 'config_version' => $project->config_version, 'kind' => 'sample', 'status' => 'running', 'started_at' => now()]);
        try {
            $result = $runner->run($source);
            $counts = ['collected' => 0, 'unchanged' => 0, 'skipped' => $result['skipped']];
            foreach ($result['items'] as $item) {
                $counts[$ingestor->ingest($run, $item)]++;
            }
            $error = count($result['errors']) ? Str::limit(json_encode($result['errors']), 2000) : null;
            $run->update($counts + ['diagnostics' => $result['attempts'] ?? [], 'status' => $error ? 'partial' : 'completed', 'error' => $error, 'finished_at' => now()]);
            $this->info($counts['collected'].' sample entries imported into review. Scheduled collection remains unchanged.');

            return $error ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable $e) {
            $run->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 2000), 'finished_at' => now()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
