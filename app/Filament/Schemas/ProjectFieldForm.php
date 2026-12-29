<?php

namespace App\Filament\Schemas;

use App\Models\Entry;
use App\Models\Project;
use App\Services\ProjectFields;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

class ProjectFieldForm
{
    public static function components(Project $project, bool $original = false): array
    {
        $components = [];
        foreach ($project->field_schema ?? [] as $field) {
            if ($original ? ! ($field['collect'] ?? false) : ! ($field['editable'] ?? true)) {
                continue;
            }
            $key = ($original ? 'raw_payload.' : 'working_payload.').$field['key'];
            $component = match ($field['type']) {
                'textarea' => Textarea::make($key)->rows($original && $field['key'] === 'body' ? 20 : 3)->maxLength($field['max_length'] ?? 10000),
                'select' => Select::make($key)->options(app(ProjectFields::class)->options($project, $field)),
                'multiselect' => CheckboxList::make($key)->options(app(ProjectFields::class)->options($project, $field)),
                'number' => TextInput::make($key)->numeric()->suffix($field['unit'] ?? null)->minValue($field['min'] ?? null)->maxValue($field['max'] ?? null),
                'boolean' => Toggle::make($key),
                'date' => DatePicker::make($key),
                'url' => TextInput::make($key)->url()->maxLength($field['max_length'] ?? 2048),
                default => TextInput::make($key)->maxLength($field['max_length'] ?? 255),
            };
            $component->label($field['label'])->helperText($field['meaning'] ?? null);
            if ($original) {
                $component->disabled()->dehydrated(false);
            } else {
                $component->required($field['required_on_draft'] ?? false);
                if ($project->slug === 'security-observatory') {
                    $component->helperText(function (?Entry $record) use ($field) {
                        $evidence = $record?->incident_assessment['evidence'][$field['key']] ?? null;
                        if ($field['key'] === 'election_related' && ($role = $record?->incident_assessment['observer_role'] ?? null)) {
                            return 'Reported observer role: '.$role.'. Source evidence: '.$evidence;
                        }
                        if ($evidence) {
                            return 'Source evidence: '.$evidence;
                        }
                        if (($record?->incident_assessment['scope'] ?? null) === 'Aggregate report') {
                            $hint = match ($field['key']) {
                                'lga', 'place', 'ward' => 'Enter a location only when the source ties it to a specific incident.',
                                'date', 'duration' => 'The report covers a reporting period. An individual incident needs its own timing.',
                                'relations', 'actor_2', 'sub_event_type', 'event_type' => 'The roundup covers multiple cases. Enter details only for an identifiable incident.',
                                'fatalities', 'injuries', 'casualty_evidence' => 'Use an explicit casualty statement for a specific incident. Arrests and rescues do not establish a casualty count.',
                                default => null,
                            };
                            if ($hint) {
                                return $hint;
                            }
                        }

                        return in_array($field['key'], ['fatalities', 'injuries'], true)
                            ? 'Leave blank when the count is unknown.' : null;
                    });
                }
            }
            $components[] = $component;
        }

        return $components;
    }
}
