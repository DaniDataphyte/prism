<?php

namespace App\Console\Commands;

use App\Exceptions\ScraperBusy;
use App\Exceptions\ScraperException;
use App\Models\Project;
use App\Services\ScraperRunner;
use Illuminate\Console\Command;

class TestSource extends Command
{
    protected $signature = 'prism:test-source {project} {source} {--sample : Also test article extraction on a small current-feed sample} {--enable : Enable only after a successful article sample}';

    protected $description = 'Probe feed access and parsing without importing entries or claiming archive coverage';

    public function handle(ScraperRunner $runner): int
    {
        $source = Project::where('slug', $this->argument('project'))->firstOrFail()->sources()->where('slug', $this->argument('source'))->firstOrFail();
        $testedConfiguration = $source->configuration;
        try {
            $result = $runner->run($source, true);
            if ($this->option('sample') || $this->option('enable')) {
                $sampleSource = clone $source;
                $sampleSource->configuration = array_replace($source->configuration, ['limit' => 3]);
                $sample = $runner->run($sampleSource);
                $result = $sample;
                $this->line(count($sample['items']).' matching articles extracted; '.count($sample['errors']).' extraction errors; '.$sample['skipped'].' skipped.');
                if (! count($sample['items']) || count($sample['errors'])) {
                    throw new \RuntimeException('Article sample did not pass: '.json_encode($sample['errors'] ?: ['No relevant dated articles in the current feed.']));
                }
                $source->refresh();
            }
            $source->refresh();
            if ($source->configuration != $testedConfiguration) {
                throw new \RuntimeException('Source configuration changed during testing. Run the test again.');
            }
            $source->update(['last_method' => $result['mode'] ?? $source->configuration['adapter'], 'last_diagnostics' => $result['attempts'] ?? [], 'health' => ($this->option('sample') || $this->option('enable')) ? 'sample-verified' : 'feed-verified', 'last_error' => null, 'last_checked_at' => now(), 'is_enabled' => $this->option('enable') || $source->is_enabled]);
            $this->info('Verified collection method: '.($result['mode'] ?? $source->configuration['adapter']).'. Historical completeness still needs review.');

            return self::SUCCESS;
        } catch (ScraperBusy $e) {
            $this->warn($e->getMessage());

            return self::FAILURE;
        } catch (\Throwable $e) {
            $source->update(['last_diagnostics' => $e instanceof ScraperException ? $e->diagnostics : ($result['attempts'] ?? []), 'health' => 'failed', 'is_enabled' => false, 'last_error' => $e->getMessage(), 'last_checked_at' => now()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
