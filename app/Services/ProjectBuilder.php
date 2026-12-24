<?php

namespace App\Services;

use App\Models\LibrarySource;
use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectBuilder
{
    public function availableFields(User $user): array
    {
        $fields = [];
        foreach ($user->visibleProjects()->orderBy('name')->get() as $project) {
            foreach ($project->field_schema ?? [] as $field) {
                if (in_array($field['key'], ['title', 'published_at'], true)) {
                    continue;
                }
                if (isset($field['options_from'])) {
                    $field['options'] = app(ProjectFields::class)->options($project, $field);
                    unset($field['options_from']);
                }
                $fields[$project->id.'.'.$field['key']] = ['name' => $project->name.' — '.$field['label'], 'field' => $field];
            }
        }

        return $fields;
    }

    public function team(User $user)
    {
        return User::where('is_active', true)->whereIn('role', ['editor', 'supervisor'])
            ->when($user->role !== 'admin', fn ($q) => $q->whereHas('projects', fn ($p) => $p->whereIn('projects.id', $user->visibleProjects()->select('projects.id'))));
    }

    public function definition(User $user, array $data): array
    {
        abort_unless($user->canCertifySources(), 403);
        $templates = config('project_templates');
        Validator::make($data, [
            'template' => ['required', Rule::in(['blank', ...array_keys($templates)])],
            'entry_unit' => 'required|string|max:255',
            'sources' => 'sometimes|array', 'members' => 'sometimes|array',
            'custom' => 'sometimes|array', 'custom.*.type' => ['required', Rule::in(ProjectFields::TYPES)],
            'custom.*.label' => 'required|string|max:255', 'custom.*.key' => 'required|string|max:64',
            'custom.*.choices' => 'nullable|array', 'custom.*.choices.*' => 'required|string|max:255',
            'reuse' => 'sometimes|array', 'reuse.*' => 'required|string',
        ])->validate();
        $fields = [
            ['key' => 'title', 'label' => 'Title', 'type' => 'text', 'collect' => true, 'required_on_draft' => true],
            ['key' => 'published_at', 'label' => 'Article publication date', 'type' => 'datetime', 'collect' => true, 'required_on_draft' => true],
            ...($templates[$data['template']]['fields'] ?? []),
        ];
        $available = $this->availableFields($user);
        foreach ($data['reuse'] ?? [] as $key) {
            if (! isset($available[$key])) {
                throw ValidationException::withMessages(['reuse' => 'Choose a field from an accessible project.']);
            }
            $fields[] = $available[$key]['field'];
        }
        foreach ($data['custom'] ?? [] as $input) {
            $field = Arr::only($input, ['label', 'key', 'type', 'meaning', 'required', 'collect', 'export']);
            if (in_array($field['type'], ['select', 'multiselect'], true)) {
                $choices = array_values(array_unique($input['choices'] ?? []));
                if (! $choices) {
                    throw ValidationException::withMessages(['custom' => 'Provide choices for '.$field['label'].'.']);
                }
                $field['options'] = array_combine($choices, $choices);
            }
            if ($field['type'] === 'number') {
                $field += array_filter(Arr::only($input, ['integer', 'min', 'max', 'unit']), fn ($v) => filled($v));
                if (isset($field['min'], $field['max']) && $field['min'] > $field['max']) {
                    throw ValidationException::withMessages(['custom' => 'Maximum must be at least the minimum for '.$field['label'].'.']);
                }
            }
            if (filled($input['max_length'] ?? null) && in_array($field['type'], ['text', 'textarea', 'url'], true)) {
                $field['max_length'] = $input['max_length'];
            }
            if (filled($input['map_from'] ?? null) && ($field['collect'] ?? false)) {
                $field['map_from'] = $input['map_from'];
            }
            $defaultKey = match ($field['type']) {
                'select' => 'default_choice', 'multiselect' => 'default_multi', 'date' => 'default_date',
                'datetime' => 'default_datetime', 'boolean' => 'default_bool', default => 'default_value',
            };
            if (filled($input[$defaultKey] ?? null)) {
                $field['default'] = $input[$defaultKey];
            }
            $fields[] = $field;
        }
        foreach ($fields as $index => $field) {
            $fields[$index]['api'] = $field['export'] ?? true;
        }

        $definition = Arr::only($data, ['name', 'slug', 'starts_on', 'description', 'keywords', 'entry_unit', 'template'])
            + ['schema_version' => 1, 'fields' => $fields, 'topics' => [], 'keywords' => [], 'sources' => []];

        $definition['reporting'] = ['unit' => $data['report_unit'] ?? 'article', 'origins' => (bool) ($data['track_origins'] ?? false), 'compare' => array_values($data['compare'] ?? [])];
        app(DefinitionValidator::class)->validate($definition);
        foreach ($definition['fields'] as $index => $field) {
            if (isset($field['default'])) {
                $sample = new Project(['starts_on' => $definition['starts_on'], 'field_schema' => [$field]]);
                $values = app(ProjectFields::class)->validate($sample, [$field['key'] => $field['default']]);
                $definition['fields'][$index]['default'] = $values[$field['key']];
            }
        }

        return $definition;
    }

    public function create(User $user, array $data): Project
    {
        $definition = $this->definition($user, $data);

        return DB::transaction(function () use ($definition, $data, $user) {
            $project = app(ProjectRegistry::class)->sync($definition, createOnly: true);
            $roleId = ProjectRole::where('name', 'Editor')->value('id') ?? ProjectRole::min('id');
            if ($user->role !== 'admin') {
                $user->projects()->attach($project, ['project_role_id' => $roleId]);
            }
            foreach (array_unique($data['members'] ?? []) as $id) {
                $memberRole = ProjectRole::findOrFail($data['member_role_id'] ?? $roleId);
                $this->team($user)->findOrFail($id)->projects()->attach($project, ['project_role_id' => $memberRole->id]);
            }
            foreach (array_unique($data['sources'] ?? []) as $id) {
                app(SourceLibrary::class)->attach(LibrarySource::findOrFail($id), $project, $user);
            }

            return $project;
        });
    }
}
