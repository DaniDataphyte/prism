<?php

namespace App\Services;

use App\Exceptions\ScraperBusy;
use App\Exceptions\ScraperException;
use App\Models\LibrarySource;
use App\Models\Source;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

class ScraperRunner
{
    public function run(Source $source, bool $probe = false): array
    {
        if ($source->library_source_id && LibrarySource::whereKey($source->library_source_id)->where('suspended', true)->exists()) {
            throw new \RuntimeException('This library source has been suspended.');
        }
        $config = $source->configuration + ['limit' => config('prism.max_items_per_run')];
        $config['probe'] = $probe;
        $project = $source->project;
        if ($project->collection_keywords !== null) {
            $config['keywords'] = $project->collection_keywords;
        }
        $config['project_slug'] = $project->slug;
        $config['starts_on'] = $project->starts_on->toIso8601String();
        $config['ends_at'] = $project->coverage_ends_at?->toIso8601String();
        $timeout = (int) config('prism.worker_timeout');
        if ($project->collection_deadline) {
            $timeout = min($timeout, $project->collection_deadline->timestamp - now()->timestamp);
            if ($timeout <= 0) {
                throw new \RuntimeException('Collection deadline reached.');
            }
        }
        $slot = Cache::lock('prism:scraper-slot', $timeout + 45);
        if (! $slot->get()) {
            throw new ScraperBusy('Another scrape is running. Retry when the shared worker is available.');
        }
        try {
            return $this->execute($config, $timeout);
        } finally {
            $slot->release();
        }
    }

    private function execute(array $config, int $timeout): array
    {
        $process = new Process([config('prism.python'), base_path('scraper/worker.py')], base_path(), null, json_encode($config, JSON_THROW_ON_ERROR), $timeout);
        $process->run();
        $result = json_decode($process->getOutput(), true);
        if (! $process->isSuccessful() || ! is_array($result) || isset($result['error'])) {
            throw new ScraperException($result['error'] ?? 'Scraper process failed. Check Python dependencies and the worker logs.', $result['attempts'] ?? []);
        }

        return $result;
    }
}
