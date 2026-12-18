<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Exports;
use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Resources\Sources\SourceResource;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class Metrics extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $project = Filament::getTenant()->fresh();

        return [
            Stat::make('Awaiting review', $project->entries()->where('status', 'pending')->count())->description('Entries in this project')->descriptionIcon('heroicon-o-inbox')->color('warning')->url(EntryResource::getUrl()),
            Stat::make('Published entries', $project->entries()->whereNotNull('published_payload')->count())->description('Available through CSV and API')->descriptionIcon('heroicon-o-check-badge')->color('success')->url(Exports::getUrl()),
            Stat::make('Collection', $project->is_active ? 'Active' : 'Paused')->description($project->sources()->where('is_enabled', true)->where('paused_by_editor', false)->count().' of '.$project->sources()->count().' sources enabled')->descriptionIcon('heroicon-o-signal')->color($project->is_active ? 'success' : 'gray'),
            Stat::make('Sources needing attention', $project->sources()->whereIn('health', ['failed', 'attention', 'untested'])->count())->description('Within this project')->descriptionIcon('heroicon-o-globe-alt')->color('danger')->url(SourceResource::getUrl()),
        ];
    }
}
