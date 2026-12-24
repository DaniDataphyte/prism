<?php

namespace App\Filament\Actions;

use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Schemas\ProjectFieldForm;
use App\Models\Entry;
use App\Services\ReportEvidence;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Text;

class ReviewEvidence
{
    public static function edit(Entry $record): Action
    {
        return Action::make('reportEvidence')->label('Report evidence')->outlined()
            ->visible(fn () => filled($record->project->reporting))
            ->fillForm(fn () => ['primary_entry_id' => $record->primary_entry_id, 'claims' => $record->report_evidence['claims'] ?? array_intersect_key($record->working_payload, array_flip($record->project->reporting['compare'] ?? [])), 'origin' => $record->report_evidence['origin'] ?? null])
            ->schema(function () use ($record) {
                $project = clone $record->project;
                $project->field_schema = collect($project->field_schema)->whereIn('key', $project->reporting['compare'] ?? [])->map(fn ($f) => array_replace($f, ['editable' => true, 'required_on_draft' => false]))->values()->all();
                $inputs = ProjectFieldForm::components($project);
                foreach ($inputs as $i => $input) {
                    $input->statePath('claims.'.$project->field_schema[$i]['key'])->helperText(null);
                    if ($project->field_schema[$i]['type'] === 'boolean') {
                        $inputs[$i] = Select::make('claims.'.$project->field_schema[$i]['key'])->label($project->field_schema[$i]['label'])->options([1 => 'Yes', 0 => 'No'])->placeholder('Unknown');
                    }
                }

                return [
                    Select::make('primary_entry_id')->label('Primary record for this report')->placeholder('Use this entry as the primary record')->searchable()
                        ->options(fn () => app(ReportEvidence::class)->candidates($record))->preload()
                        ->helperText('Suggested records share a title, incident date or location. Search for another record by headline.')
                        ->getSearchResultsUsing(fn (string $search) => app(ReportEvidence::class)->candidates($record, $search))
                        ->getOptionLabelUsing(fn ($value) => $record->project->entries()->whereKey($value)->value('title')),
                    TextInput::make('origin')->label('Original evidence source')->placeholder('e.g. Police statement, 12 March')->helperText('Use the same name for a shared statement or dispatch. Leave blank when unknown.')->maxLength(255)->visible(fn () => $project->reporting['origins'] ?? false),
                    ...$inputs,
                ];
            })->action(function (array $data, $livewire) use ($record) {
                app(ReportEvidence::class)->save($record, auth()->user(), $data, (int) $livewire->data['lock_version']);
                $livewire->redirect(EntryResource::getUrl('edit', ['record' => $record]));
            });
    }

    public static function publication(Entry $entry): array
    {
        if (! $entry->project->reporting) {
            return [];
        }
        $summary = app(ReportEvidence::class)->summary($entry);
        $components = [Text::make($summary['report_count'].' report(s) from '.$summary['outlet_count'].' outlet(s).')];
        foreach ($summary['reports'] as $report) {
            $claims = collect($report['claims'])->filter(fn ($v) => filled($v))->map(fn ($v, $key) => $key.' = '.(is_scalar($v) && ! is_bool($v) ? $v : json_encode($v)))->implode(', ');
            $components[] = Text::make($report['outlet'].' · '.$report['url'].($report['origin'] ? ' · '.$report['origin'] : '').($claims ? ' · '.$claims : ''));
        }
        foreach ($summary['fields'] as $key => $field) {
            if ($field['status'] !== 'disputed') {
                continue;
            }
            if ($entry->project->reporting['unit'] === 'article') {
                $components[] = Text::make('Linked reports disagree on '.$key.'. Each article retains its own value.');

                continue;
            }
            $options = ['disputed' => 'Leave unresolved'];
            foreach ($summary['reports'] as $report) {
                if (filled($report['claims'][$key] ?? null)) {
                    $options[$report['id']] = $report['outlet'].' — '.json_encode($report['claims'][$key], JSON_UNESCAPED_UNICODE);
                }
            }
            $components[] = Select::make("decisions.$key.source")->label("Conflicting reports · $key")->options($options)->required();
            $components[] = Textarea::make("decisions.$key.reason")->label('Editorial explanation')->required()->maxLength(1500);
        }

        return $components;
    }
}
