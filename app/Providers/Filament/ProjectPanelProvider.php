<?php

namespace App\Providers\Filament;

use App\Filament\Pages\CollectionCoverage;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Exports;
use App\Filament\Pages\ProjectReports;
use App\Filament\Pages\ProjectScope;
use App\Filament\Resources\ApiCredentials\ApiCredentialResource;
use App\Filament\Resources\CollectionRuns\CollectionRunResource;
use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\SourceRequests\SourceRequestResource;
use App\Filament\Resources\Sources\SourceResource;
use App\Filament\Widgets\Metrics;
use App\Filament\Widgets\PendingEntries;
use App\Models\Project;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\View\PanelsRenderHook;

class ProjectPanelProvider extends AdminPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->basePanel($panel)
            ->default(false)
            ->id('project')
            ->path('admin/workspaces')
            ->renderHook(PanelsRenderHook::HEAD_START, fn () => view('filament.partials.workspace-sidebar-default'))
            ->tenant(Project::class, slugAttribute: 'slug', ownershipRelationship: 'project')
            ->searchableTenantMenu()
            ->resources([SourceRequestResource::class, EntryResource::class, SourceResource::class, CollectionRunResource::class, ApiCredentialResource::class])
            ->pages([Dashboard::class, ProjectScope::class, Exports::class, CollectionCoverage::class, ProjectReports::class])
            ->widgets([Metrics::class, PendingEntries::class])
            ->homeUrl(fn () => Dashboard::getUrl(panel: 'project'))
            ->navigationItems([
                NavigationItem::make('All projects')->icon('heroicon-o-arrow-left')->sort(-100)
                    ->url(fn () => ProjectResource::getUrl(panel: 'admin')),
            ]);
    }
}
