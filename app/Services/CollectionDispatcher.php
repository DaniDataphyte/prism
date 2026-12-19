<?php

namespace App\Services;

use App\Jobs\CollectSource;
use App\Models\CollectionRun;
use App\Models\Project;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CollectionDispatcher
{
    public function dispatch(Project $project, ?int $userId = null): int
    {
        $count = $this->plan($project, true, $userId);
        $this->admit();

        return $count;
    }

    public function tick(): void
    {
        foreach (Project::where('is_active', true)->lazyById() as $project) {
            $this->plan($project, false);
        }
        $this->admit();
    }

    private function plan(Project $project, bool $manual, ?int $userId = null): int
    {
        return DB::transaction(function () use ($project, $manual, $userId) {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            if (! $project->is_active || $project->collection_starts_at?->isFuture() || $project->collection_deadline?->isPast()) {
                $project->runs()->where('status', 'waiting')->update(['status' => 'cancelled', 'finished_at' => now()]);

                return 0;
            }
            DailyCollection::planHistory($project);
            $today = now(DailyCollection::ZONE)->toDateString();
            $yesterday = now(DailyCollection::ZONE)->subDay()->toDateString();
            $due = ! $project->next_collection_at?->isFuture();
            $outstanding = $project->runs()->whereIn('status', ['waiting', 'queued', 'running'])
                ->get(['source_id', 'kind', 'target_day'])->keyBy(fn ($run) => $run->source_id.':'.$run->kind.':'.$run->target_day);
            $previous = $project->runs()->where('target_day', $yesterday)->whereIn('kind', ['refresh', 'closing'])->get(['source_id', 'kind'])->groupBy('kind');
            $closingDue = ($previous->get('refresh') ?? collect())->pluck('source_id')->diff(($previous->get('closing') ?? collect())->pluck('source_id'))->flip();
            $start = $project->starts_on->copy()->timezone(DailyCollection::ZONE)->toDateString();
            $end = $project->coverage_ends_at?->copy()->timezone(DailyCollection::ZONE)->toDateString();
            if ($previous->isNotEmpty() && ! $project->runs()->where('kind', 'refresh')->where('target_day', $today)->exists()) {
                $due = true;
            }
            $plannedAt = now();
            $count = 0;
            foreach ($project->sources()->where('is_enabled', true)->where('paused_by_editor', false)->get() as $source) {
                $kinds = [];
                if (($due || $manual) && $start <= $today && (! $end || $today <= $end)) {
                    $kinds['refresh'] = $today;
                }
                if ($closingDue->has($source->id)) {
                    $kinds['closing'] = $yesterday;
                }
                foreach ($kinds as $kind => $day) {
                    if ($outstanding->has($source->id.':'.$kind.':'.$day) || $outstanding->has($source->id.':'.$kind.':')) {
                        continue;
                    }
                    $project->runs()->create(['created_at' => $plannedAt, 'target_day' => $day, 'source_id' => $source->id, 'requested_by' => $userId, 'config_version' => $project->config_version, 'status' => 'waiting', 'kind' => $kind]);
                    $count++;
                }
            }
            if ($due) {
                $project->update(['next_collection_at' => now()->addMinutes($project->refresh_minutes)]);
            }

            return $count;
        });
    }

    public function continueHistory(Project $project): void
    {
        $this->plan($project, false);
        $this->admit();
    }

    public function admit(): void
    {
        Cache::lock('prism:admission', 30)->get(function () {
            DB::transaction(function () {
                if (CollectionRun::whereIn('status', ['queued', 'running'])->where('kind', '!=', 'sample')->exists()) {
                    return;
                }
                $project = Project::where('is_active', true)
                    ->where(fn ($q) => $q->whereNull('collection_deadline')->orWhere('collection_deadline', '>', now()))
                    ->whereHas('runs', fn ($q) => $q->where('status', 'waiting'))
                    ->orderByRaw('CASE WHEN last_turn_at IS NULL THEN 0 ELSE 1 END')
                    ->orderByRaw('CASE WHEN collection_deadline <= ? THEN DATE_SUB(last_turn_at, INTERVAL 2 MINUTE) ELSE last_turn_at END', [now()->addHour()])
                    ->orderBy('id')->lockForUpdate()->first();
                if (! $project) {
                    return;
                }
                $lastKind = $project->runs()->whereNotNull('started_at')->orderByDesc('started_at')->orderByDesc('id')->value('kind');
                $preferLive = $lastKind === 'day_archive' || $lastKind === null;
                $run = $project->runs()->where('status', 'waiting')
                    ->orderByRaw("CASE WHEN kind IN ('refresh','closing') THEN ? ELSE ? END", [$preferLive ? 0 : 1, $preferLive ? 1 : 0])
                    ->oldest('id')->lockForUpdate()->firstOrFail();
                $run->update(['status' => 'queued']);
                $project->update(['last_turn_at' => now()->format('Y-m-d H:i:s.u')]);
                $job = CollectSource::dispatch($run->id)->onQueue('scraping');
                if (config('queue.default') !== 'database') {
                    $job->afterCommit();
                }
            });
        });
    }
}
