<?php

namespace App\Filament\Pages;

use App\Filament\Actions\EditProjectSchedule;
use App\Models\CollectionRun;
use App\Services\CollectionDispatcher;
use App\Services\DailyCollection;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CollectionCoverage extends Page
{
    protected static ?string $title = 'Schedule & coverage';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.collection-coverage';

    protected function getHeaderActions(): array
    {
        return [
            EditProjectSchedule::make(),
        ];
    }

    public ?string $day = null;

    protected function getViewData(): array
    {
        $project = Filament::getTenant()->fresh();
        $history = $project->runs()->where('daily_scope', DailyCollection::scope($project))->where('kind', 'day_archive');
        $latest = (clone $history)->max('target_day');
        $gaps = (clone $history)->whereIn('status', ['gap', 'partial', 'blocked', 'failed', 'cancelled'])
            ->selectRaw('target_day, COUNT(*) AS outlets')->groupBy('target_day')->orderBy('target_day')->pluck('outlets', 'target_day');
        $gap = $gaps->keys()->first();
        $incomplete = (clone $history)->where('status', '!=', 'completed')->min('target_day');
        $start = $project->starts_on->copy()->timezone(DailyCollection::ZONE)->toDateString();
        $through = $incomplete ? Carbon::parse($incomplete)->subDay()->toDateString() : $latest;
        $selected = $this->day && validator(['day' => $this->day], ['day' => 'date_format:Y-m-d'])->passes() ? $this->day : ($latest ?? $start);
        $midnight = Carbon::parse($selected, DailyCollection::ZONE)->startOfDay();
        $entryCounts = $project->entries()->where('article_published_at', '>=', $midnight->copy()->utc())
            ->where('article_published_at', '<', $midnight->copy()->addDay()->utc())
            ->selectRaw('source_id, COUNT(*) AS entries_count')->groupBy('source_id')->pluck('entries_count', 'source_id');
        $sources = $project->sources()->orderBy('name')->get();
        $rows = (clone $history)->where('target_day', $selected)->with('source')->get()->keyBy('source_id');
        $live = $project->runs()->where('target_day', $selected)->whereIn('kind', ['refresh', 'closing'])->get()->groupBy('source_id');

        $retryCount = $rows->filter(fn ($run) => $this->canRetry($run))->count();

        return compact('entryCounts', 'sources', 'gaps', 'retryCount', 'project', 'latest', 'gap', 'selected', 'rows', 'live') + ['through' => $through && $through >= $start ? $through : null];
    }

    public function retryTarget(int $id): void
    {
        $this->requeue($id, null);
    }

    public function retryDay(string $day): void
    {
        validator(['day' => $day], ['day' => 'required|date_format:Y-m-d'])->validate();
        $this->requeue(null, $day);
    }

    private function canRetry(CollectionRun $run): bool
    {
        return in_array($run->status, ['blocked', 'failed', 'gap', 'cancelled'], true)
            && DailyCollection::gap($run->source, $run->target_day) === null;
    }

    private function requeue(?int $id, ?string $day): void
    {
        abort_unless(auth()->user()->can('project-collection'), 403);
        $count = DB::transaction(function () use ($id, $day) {
            $project = Filament::getTenant()->newQuery()->whereKey(Filament::getTenant()->getKey())->lockForUpdate()->firstOrFail();
            if (! $project->is_active || $project->collection_deadline?->isPast() || $project->collection_starts_at?->isFuture()) {
                return 0;
            }
            $runs = $project->runs()->where('daily_scope', DailyCollection::scope($project))->where('kind', 'day_archive')
                ->when($id !== null, fn ($q) => $q->whereKey($id), fn ($q) => $q->where('target_day', $day))
                ->with('source')->orderBy('id')->lockForUpdate()->get();
            $count = 0;
            foreach ($runs as $run) {
                if ($this->canRetry($run)) {
                    $run->update(['status' => 'waiting', 'finished_at' => null, 'error' => null]);
                    $count++;
                }
            }

            return $count;
        });
        if ($count) {
            app(CollectionDispatcher::class)->admit();
        }
        Notification::make()->title($count ? "Queued {$count} outlet retries" : 'No eligible outlets to retry')->send();
    }
}
