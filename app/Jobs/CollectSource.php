<?php

namespace App\Jobs;

use App\Exceptions\ScraperBusy;
use App\Exceptions\ScraperException;
use App\Models\CollectionRun;
use App\Models\Project;
use App\Models\Source;
use App\Services\CollectionDispatcher;
use App\Services\DailyCollection;
use App\Services\EntryIngestor;
use App\Services\ScraperRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
        if (in_array($run->status, ['completed', 'partial', 'cancelled', 'failed', 'blocked', 'gap'], true)) {
            return;
        }
        if (($run->daily_scope && $run->daily_scope !== DailyCollection::scope($run->project)) || $run->project->collection_starts_at?->isFuture() || $run->project->collection_deadline?->isPast() || ! $run->project->is_active || ! $run->source->is_enabled || $run->source->paused_by_editor || $run->config_version !== $run->project->config_version) {
            $run->update(['status' => 'cancelled', 'finished_at' => now(), 'error' => 'Collection paused or project configuration changed.']);

            app(CollectionDispatcher::class)->admit();

            return;
        }
        $run->update(['status' => 'running', 'started_at' => now(), 'error' => null]);
        try {
            $source = clone $run->source;
            if ($run->target_day) {
                DailyCollection::configure($source, $run);
            }
            $archive = $run->kind === 'archive';
            $progress = $source->archive_progress ?? ['page' => 0];
            if ($archive) {
                $source->configuration = array_merge($source->configuration, ['archive_task' => $progress]);
            }
            $result = $runner->run($source);
            DB::transaction(function () use ($run, $result, $ingestor, $archive, $progress) {
                $project = Project::whereKey($run->project_id)->lockForUpdate()->firstOrFail();
                $source = Source::whereKey($run->source_id)->lockForUpdate()->firstOrFail();
                if (! $project->is_active || $project->collection_starts_at?->isFuture() || $project->collection_deadline?->isPast() || ! $source->is_enabled || $source->paused_by_editor || $source->configuration != $run->source->configuration || $project->config_version !== $run->config_version || $project->starts_on != $run->project->starts_on || $project->coverage_ends_at != $run->project->coverage_ends_at) {
                    $run->update(['status' => 'cancelled', 'finished_at' => now()]);

                    return;
                }
                $counts = ['collected' => 0, 'unchanged' => 0, 'skipped' => $result['skipped']];
                foreach ($result['items'] as $payload) {
                    if ($run->target_day && Carbon::parse($payload['published_at'])->timezone(DailyCollection::ZONE)->toDateString() !== $run->target_day) {
                        $counts['skipped']++;

                        continue;
                    }
                    $counts[$ingestor->ingest($run, $payload)]++;
                }
                $error = count($result['errors']) ? Str::limit(json_encode($result['errors']), 2000) : null;
                if ($archive) {
                    $remaining = $result['remaining'];
                    $page = $progress['page'] + (empty($remaining) ? 1 : 0);
                    $source->archive_progress = [
                        'page' => $page, 'remaining' => $remaining ?: null,
                        'status' => $error ? 'blocked' : ($page >= count($source->configuration['archive_urls']) ? 'traversed' : 'pending'),
                        'error' => $error,
                    ];
                }
                if ($run->kind === 'day_archive') {
                    DailyCollection::saveBatch($run, $source, $result, $counts, $error);

                    return;
                }
                $run->update($counts + ['status' => $error ? 'partial' : 'completed', 'error' => $error, 'finished_at' => now(), 'diagnostics' => $result['attempts'] ?? []]);
                $source->update(['last_method' => $result['mode'] ?? $source->configuration['adapter'], 'last_diagnostics' => $result['attempts'] ?? [], 'health' => $error ? 'attention' : 'healthy', 'last_error' => $error, 'last_checked_at' => now()]);
            });
        } catch (ScraperBusy $busy) {
            $run->update(['status' => 'waiting', 'started_at' => null]);

            return;
        } catch (\Throwable $error) {
            $run->update(['error' => Str::limit($error->getMessage(), 2000), 'diagnostics' => $error instanceof ScraperException ? $error->diagnostics : []]);
            $run->source->update(['last_diagnostics' => $error instanceof ScraperException ? $error->diagnostics : [], 'health' => 'failed', 'last_error' => Str::limit($error->getMessage(), 2000), 'last_checked_at' => now()]);
            throw $error;
        }

        if ($run->kind === 'day_archive') {
            app(CollectionDispatcher::class)->continueHistory($run->project);
        } else {
            app(CollectionDispatcher::class)->admit();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        DB::transaction(function () use ($exception) {
            $run = CollectionRun::whereKey($this->runId)->lockForUpdate()->first();
            if (! $run || ! in_array($run->status, ['queued', 'running'], true)) {
                return;
            }
            $error = Str::limit($exception?->getMessage() ?? 'Collection job failed.', 2000);
            $run->update(['status' => 'failed', 'error' => $error, 'finished_at' => now()]);
            if ($run->kind === 'archive' && $run->config_version === $run->project->config_version) {
                $source = Source::whereKey($run->source_id)->lockForUpdate()->firstOrFail();
                $source->update(['archive_progress' => array_merge(['page' => 0], $source->archive_progress ?? [], ['status' => 'blocked', 'error' => $error])]);
            }
        });
        app(CollectionDispatcher::class)->admit();
    }
}
