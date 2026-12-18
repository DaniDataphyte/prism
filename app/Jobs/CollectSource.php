<?php

namespace App\Jobs;

use App\Exceptions\ScraperException;
use App\Models\CollectionRun;
use App\Services\EntryIngestor;
use App\Services\ScraperRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

class CollectSource implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 660;

    public bool $failOnTimeout = true;

    public function __construct(public int $runId) {}

    public function backoff(): array
    {
        return [60, 180];
    }

    public function handle(ScraperRunner $runner, EntryIngestor $ingestor): void
    {
        $run = CollectionRun::with(['project', 'source'])->findOrFail($this->runId);
        if (in_array($run->status, ['completed', 'partial', 'cancelled'], true)) {
            return;
        }
        if (! $run->project->is_active || ! $run->source->is_enabled || $run->source->paused_by_editor || $run->config_version !== $run->project->config_version) {
            $run->update(['status' => 'cancelled', 'finished_at' => now(), 'error' => 'Collection paused or project configuration changed.']);

            return;
        }
        $run->update(['status' => 'running', 'started_at' => now(), 'error' => null]);
        try {
            $result = $runner->run($run->source);
            $counts = ['collected' => 0, 'unchanged' => 0, 'skipped' => $result['skipped']];
            foreach ($result['items'] as $payload) {
                // Honour a pause while the worker was fetching articles.
                $project = $run->project->fresh();
                $source = $run->source->fresh();
                if (! $project->is_active || ! $source->is_enabled || $source->paused_by_editor || $project->config_version !== $run->config_version) {
                    $run->update(['status' => 'cancelled', 'finished_at' => now()]);

                    return;
                }
                $counts[$ingestor->ingest($run, $payload)]++;
            }
            $error = count($result['errors']) ? Str::limit(json_encode($result['errors']), 2000) : null;
            $run->update($counts + ['status' => $error ? 'partial' : 'completed', 'error' => $error, 'finished_at' => now(), 'diagnostics' => $result['attempts'] ?? []]);
            $run->source->update(['last_method' => $result['mode'] ?? $run->source->configuration['adapter'], 'last_diagnostics' => $result['attempts'] ?? [], 'health' => $error ? 'attention' : 'healthy', 'last_error' => $error, 'last_checked_at' => now()]);
        } catch (\Throwable $error) {
            $run->update(['error' => Str::limit($error->getMessage(), 2000), 'diagnostics' => $error instanceof ScraperException ? $error->diagnostics : []]);
            $run->source->update(['last_diagnostics' => $error instanceof ScraperException ? $error->diagnostics : [], 'health' => 'failed', 'last_error' => Str::limit($error->getMessage(), 2000), 'last_checked_at' => now()]);
            throw $error;
        }
    }

    public function failed(?\Throwable $exception): void
    {
        CollectionRun::whereKey($this->runId)->update(['status' => 'failed', 'error' => Str::limit($exception?->getMessage() ?? 'Collection job failed.', 2000), 'finished_at' => now()]);
    }
}
