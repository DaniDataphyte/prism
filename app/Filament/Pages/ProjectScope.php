<?php

namespace App\Filament\Pages;

use App\Filament\Actions\EditProjectAi;
use App\Filament\Actions\EditProjectSchedule;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class ProjectScope extends Page
{
    protected static ?string $title = 'Scope & topics';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.pages.project-scope';

    protected function getHeaderActions(): array
    {
        return [EditProjectSchedule::make(), EditProjectAi::make()];
    }

    protected function getViewData(): array
    {
        $project = Filament::getTenant();
        $snapshot = DB::table('project_definitions')->where('project_id', $project->id)
            ->where('version', $project->config_version)->value('definition');

        return ['entryUnit' => json_decode($snapshot ?? '{}', true)['entry_unit'] ?? null];
    }

    public function getSubheading(): ?string
    {
        return Filament::getTenant()->name;
    }
}
