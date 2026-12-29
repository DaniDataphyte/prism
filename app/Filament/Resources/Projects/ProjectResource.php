<?php

namespace App\Filament\Resources\Projects;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\NedoInbox;
use App\Filament\Pages\NedoPosts;
use App\Models\Project;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-folder';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return auth()->user()->visibleProjects()->withCount(['entries as pending_entries_count' => fn (Builder $query) => $query->where('status', 'pending')]);
    }

    public static function workspaceUrl(Project $project): string
    {
        if ($project->slug === 'nedo-election-updates') {
            $page = auth()->user()?->allowsProject($project, 'review') ? NedoInbox::class : NedoPosts::class;

            return $page::getUrl(panel: 'project', tenant: $project);
        }

        return Dashboard::getUrl(panel: 'project', tenant: $project);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProjects::route('/')];
    }
}
