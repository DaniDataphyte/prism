<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectFields
{
    public const TYPES = ['text', 'textarea', 'select', 'multiselect', 'number', 'boolean', 'date', 'datetime', 'url'];

    public function validate(Project $project, array $payload, bool $publish = false, bool $scrapedOnly = false): array
    {
        $rules = [];
        foreach ($project->field_schema ?? [] as $field) {
            if ($scrapedOnly && ! ($field['collect'] ?? false)) {
                continue;
            }
            $key = $field['key'];
            $required = ($publish && ($field['required'] ?? false)) || (! $scrapedOnly && ($field['required_on_draft'] ?? false));
            $rule = [$required ? 'required' : 'nullable'];
            $type = $field['type'];
            if (in_array($type, ['text', 'textarea', 'url'], true)) {
                $rule[] = 'string';
                $rule[] = 'max:'.($field['max_length'] ?? ($type === 'textarea' ? 10000 : 255));
                if ($type === 'url') {
                    $rule[] = 'url:http,https';
                }
            } elseif (in_array($type, ['date', 'datetime'], true)) {
                $rule[] = 'date';
                if ($key === 'published_at') {
                    $rule[] = 'after_or_equal:'.$project->starts_on->toDateString();
                }
            } elseif ($type === 'number') {
                $rule[] = ($field['integer'] ?? false) ? 'integer' : 'numeric';
                foreach (['min', 'max'] as $bound) {
                    if (isset($field[$bound])) {
                        $rule[] = $bound.':'.$field[$bound];
                    }
                }
            } elseif ($type === 'boolean') {
                $rule[] = 'boolean';
            } elseif ($type === 'multiselect') {
                $rule[] = 'array';
                if ($required) {
                    $rule[] = 'min:1';
                }
                $rules[$key.'.*'] = ['string', Rule::in(array_keys($this->options($project, $field)))];
            } elseif ($type === 'select') {
                $rule[] = Rule::in(array_keys($this->options($project, $field)));
            }
            $rules[$key] = $rule;
        }
        if ($project->slug === 'security-observatory' && $publish && ($payload['election_violence'] ?? null) === 'yes') {
            $rules['election_related'][] = Rule::in(['yes']);
        }
        if ($project->slug === 'election-issues-2027' && ! $scrapedOnly && is_array($payload['topics'] ?? null)
            && in_array(ElectionDraft::NO_TOPIC, $payload['topics'], true) && count($payload['topics']) > 1) {
            throw ValidationException::withMessages(['topics' => 'Choose one or more issue topics, or select the none-applicable option on its own.']);
        }
        $result = Validator::make($payload, $rules)->validate();
        foreach ($project->field_schema ?? [] as $field) {
            $key = $field['key'];
            if (! isset($result[$key])) {
                continue;
            }
            if ($field['type'] === 'number') {
                $result[$key] = $result[$key] + 0;
            }
            if ($field['type'] === 'boolean') {
                $result[$key] = (bool) $result[$key];
            }
        }

        return $result;
    }

    public function options(Project $project, array $field): array
    {
        if ($project->slug === 'election-issues-2027' && $field['key'] === 'topics') {
            return ($project->topics ?? []) + [ElectionDraft::NO_TOPIC => 'None of these issue topics applies'];
        }

        return ($field['options_from'] ?? null) === 'topics' ? ($project->topics ?? []) : ($field['options'] ?? []);
    }
}
