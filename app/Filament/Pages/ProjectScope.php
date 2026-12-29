<?php

namespace App\Filament\Pages;

use App\Filament\Actions\EditProjectAi;
use App\Filament\Actions\EditProjectSchedule;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TagsInput;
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
        $project = Filament::getTenant();

        return [
            Action::make('keywords')->label('Edit collection keywords')
                ->authorize(fn () => auth()->user()->allowsProject($project, 'review'))
                ->fillForm(function () use ($project) {
                    $definition = DB::table('project_definitions')->where('project_id', $project->id)
                        ->where('version', $project->config_version)->value('definition');

                    return ['keywords' => $project->collection_keywords ?? json_decode($definition ?? '{}', true)['keywords'] ?? []];
                })
                ->schema([TagsInput::make('keywords')->label('Collection keywords')
                    ->helperText('Press Enter to add a word or phrase. Remove a tag to stop using it. An empty list allows all candidates through keyword discovery.')
                    ->rules(['array', 'max:250'])->nestedRecursiveRules(['string', 'max:120'])])
                ->action(fn (array $data) => $project->update(['collection_keywords' => array_values(array_unique(array_filter(array_map('trim', $data['keywords'] ?? []), 'strlen')))])),
            EditProjectSchedule::make(), EditProjectAi::make()->visible($project->slug !== 'security-observatory'),
        ];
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
