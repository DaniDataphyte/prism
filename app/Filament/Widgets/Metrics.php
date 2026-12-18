<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Exports;
use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Sources\SourceResource;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

class Metrics extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $project = Filament::getTenant()->fresh();

        $last = $project->runs()->where('kind', 'refresh')
            ->selectRaw("created_at, MAX(finished_at) AS ended, COUNT(*) AS sources, SUM(collected) AS changed, SUM(unchanged) AS unchanged_count, SUM(status IN ('failed', 'cancelled', 'partial')) AS exceptions")
            ->groupBy('created_at')->havingRaw('COUNT(finished_at) = COUNT(*)')->orderByDesc('created_at')->first();
        $next = $project->next_collection_at;
        if ($project->collection_starts_at && (! $next || $next->lt($project->collection_starts_at))) {
            $next = $project->collection_starts_at;
        }
        $scheduled = $project->is_active && ! $project->collection_deadline?->isPast()
            && (! $next || ! $project->collection_deadline || $next->lte($project->collection_deadline));

        return [
            Stat::make('Awaiting review', $project->entries()->where('status', 'pending')->count())->description('Entries in this project')->descriptionIcon('heroicon-o-inbox')->color('warning')->url(EntryResource::getUrl()),
            Stat::make('Published entries', $project->entries()->whereNotNull('published_payload')->count())->description('Available through CSV and API')->descriptionIcon('heroicon-o-check-badge')->color('success')->url(Exports::getUrl()),
            Stat::make('Collection', $project->is_active ? 'Active' : 'Paused')->description($project->sources()->where('is_enabled', true)->where('paused_by_editor', false)->count().' of '.$project->sources()->count().' sources enabled')->descriptionIcon('heroicon-o-signal')->color($project->is_active ? 'success' : 'gray'),
            Stat::make('Last finished refresh', $last?->ended ? Carbon::parse($last->ended)->format('d M H:i').' UTC' : 'Awaiting first pass')
                ->description($last ? "{$last->sources} source runs · {$last->changed} new or updated · {$last->unchanged_count} unchanged · {$last->exceptions} partial, failed or cancelled" : 'Updates after the source runs finish'),
            Stat::make('Next refresh', $scheduled ? ($next?->isFuture() ? $next->format('d M H:i').' UTC' : 'Due now') : 'Unscheduled')
                ->description("Every {$project->refresh_minutes} minutes")
                ->url(auth()->user()?->role === 'admin' ? ProjectResource::getUrl('index', ['action' => 'collectionSettings'], panel: 'admin', tenant: null) : null),
            Stat::make('Sources needing attention', $project->sources()->whereIn('health', ['failed', 'attention', 'untested'])->count())->description('Within this project')->descriptionIcon('heroicon-o-globe-alt')->color('danger')->url(SourceResource::getUrl()),
        ];
    }
}
