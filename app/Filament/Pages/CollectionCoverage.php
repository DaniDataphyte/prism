<?php

namespace App\Filament\Pages;

use App\Filament\Actions\EditProjectSchedule;
use App\Services\CollectionDispatcher;
use App\Services\DailyCollection;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CollectionCoverage extends Page
{
    protected static ?string $title = 'Schedule & coverage';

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
        $gap = (clone $history)->whereIn('status', ['gap', 'partial', 'blocked', 'failed', 'cancelled'])->min('target_day');
        $incomplete = (clone $history)->where('status', '!=', 'completed')->min('target_day');
        $start = $project->starts_on->copy()->timezone(DailyCollection::ZONE)->toDateString();
        $through = $incomplete ? Carbon::parse($incomplete)->subDay()->toDateString() : $latest;
        $selected = $this->day ?: ($latest ?? $start);
        $rows = (clone $history)->where('target_day', $selected)->get()->keyBy('source_id');
        $live = $project->runs()->where('target_day', $selected)->whereIn('kind', ['refresh', 'closing'])->get()->groupBy('source_id');

        return compact('project', 'latest', 'gap', 'selected', 'rows', 'live') + ['through' => $through && $through >= $start ? $through : null];
    }

    public function retryTarget(int $id): void
    {
        $project = Filament::getTenant()->fresh();
        DB::transaction(function () use ($project, $id) {
            $run = $project->runs()->whereKey($id)->where('daily_scope', DailyCollection::scope($project))->where('kind', 'day_archive')->lockForUpdate()->firstOrFail();
            if (in_array($run->status, ['blocked', 'failed', 'gap', 'cancelled'], true) && DailyCollection::gap($run->source, $run->target_day) === null) {
                $run->update(['status' => 'waiting', 'finished_at' => null, 'error' => null]);
            }
        });
        app(CollectionDispatcher::class)->admit();
    }
}
