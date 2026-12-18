<?php

namespace App\Services;

use App\Exceptions\ScraperException;
use App\Models\Source;
use Symfony\Component\Process\Process;

class ScraperRunner
{
    public function run(Source $source, bool $probe = false): array
    {
        $config = $source->configuration + ['limit' => config('prism.max_items_per_run')];
        $config['probe'] = $probe;
        $process = new Process([config('prism.python'), base_path('scraper/worker.py')], base_path(), null, json_encode($config, JSON_THROW_ON_ERROR), config('prism.worker_timeout'));
        $process->run();
        $result = json_decode($process->getOutput(), true);
        if (! $process->isSuccessful() || ! is_array($result) || isset($result['error'])) {
            throw new ScraperException($result['error'] ?? 'Scraper process failed. Check Python dependencies and the worker logs.', $result['attempts'] ?? []);
        }

        return $result;
    }
}
