<?php

namespace App\Filament\Actions;

use App\Models\Project;
use App\Services\CollectionSettings;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\DB;

class EditProjectSchedule
{
    public static function make(): Action
    {
        $timezone = config('prism.display_timezone');

        return Action::make('schedule')->authorize(fn () => auth()->user()->can('project-collection'))->label('Edit dates & timing')->modalHeading('Project dates and collection timing')->modalSubmitActionLabel('Save timing')
            ->fillForm(fn () => ['window_type' => Filament::getTenant()->coverage_ends_at ? 'range' : 'ongoing', 'starts_on' => Filament::getTenant()->starts_on->toDateTimeString()] + Filament::getTenant()->only(['refresh_minutes', 'collection_starts_at', 'coverage_ends_at', 'collection_deadline']))
            ->schema([
                Section::make('Data time frame')->description('Choose which articles to include by publication time.')->schema([
                    Radio::make('window_type')->label('Coverage')->options(['ongoing' => 'From a start time onward', 'range' => 'Date and time range'])->inline()->live()->required(),
                    DateTimePicker::make('starts_on')->label('Published from ('.$timezone.')')->timezone($timezone)->required(),
                    DateTimePicker::make('coverage_ends_at')->label('Published through ('.$timezone.')')->timezone($timezone)
                        ->visible(fn ($get) => $get('window_type') === 'range')->required()->rules(fn ($get) => ['after_or_equal:'.$get('starts_on')]),
                ]),
                Section::make('Scraping schedule')->schema([
                    TextInput::make('refresh_minutes')->label('Collect every (minutes)')->disabled(fn () => CollectionSettings::interval() !== null)->helperText(fn () => CollectionSettings::interval() !== null ? 'Set application-wide in Projects → Collection settings.' : null)->integer()->minValue(1)->maxValue(525600)->required(),
                    DateTimePicker::make('collection_starts_at')->label('Start collecting ('.$timezone.')')->timezone($timezone),
                    DateTimePicker::make('collection_deadline')->label('Stop collecting ('.$timezone.')')->timezone($timezone)
                        ->rules(fn ($get) => ['after_or_equal:'.max($get('window_type') === 'range' ? $get('coverage_ends_at') : '', $get('collection_starts_at') ?: '', $get('starts_on'))]),
                ]),
            ])->action(function (array $data) {
                if ($data['window_type'] === 'ongoing') {
                    $data['coverage_ends_at'] = null;
                }
                unset($data['window_type']);
                DB::transaction(function () use ($data) {
                    $project = Project::whereKey(Filament::getTenant()->id)->lockForUpdate()->firstOrFail();
                    if (CollectionSettings::interval() !== null) {
                        unset($data['refresh_minutes']);
                    }
                    $project->fill($data);
                    if ($project->isDirty(['starts_on', 'coverage_ends_at'])) {
                        $project->sources()->update(['archive_progress' => null]);
                    }
                    $project->next_collection_at = null;
                    $project->save();
                });
                Filament::getTenant()->refresh();
            });
    }
}
