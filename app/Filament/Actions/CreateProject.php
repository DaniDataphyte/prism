<?php

namespace App\Filament\Actions;

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\LibrarySource;
use App\Models\ProjectRole;
use App\Models\SourceType;
use App\Services\ProjectBuilder;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateProject
{
    public static function action(): Action
    {
        return Action::make('createProject')->label('Create project')
            ->visible(fn () => auth()->user()?->canCertifySources())
            ->steps([
                Step::make('Project scope')->schema([
                    TextInput::make('name')->label('Project name')->required()->maxLength(255)->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, ?string $old, Get $get, Set $set) {
                            if (blank($get('slug')) || $get('slug') === self::slug($old)) {
                                $set('slug', self::slug($state));
                            }
                        }),
                    TextInput::make('slug')->label('Workspace address')->required()->live(onBlur: true)
                        ->afterStateUpdated(fn (?string $state, Set $set) => $set('slug', self::slug($state)))
                        ->mutateStateForValidationUsing(fn (?string $state) => self::slug($state))
                        ->dehydrateStateUsing(fn (?string $state) => self::slug($state))
                        ->regex('/^[a-z][a-z0-9-]{1,99}$/')->unique('projects', 'slug'),
                    Textarea::make('description')->label('Monitoring scope')->required(),
                    Select::make('report_unit')->label('Publish one entry per')->options(['article' => 'Article', 'incident' => 'Incident', 'issue' => 'Issue'])->default('article')->required()->live(),
                    Toggle::make('track_origins')->label('Track shared and independent evidence origins'),
                    TextInput::make('entry_unit')->label('What does one entry represent?')->required()->placeholder('One published report about food prices'),
                    DatePicker::make('starts_on')->label('Include articles published from')->required(),
                    TagsInput::make('keywords')->label('Collection keywords'),
                ]),
                Step::make('Entry fields')->schema([
                    Select::make('template')->label('Starting template')
                        ->options(fn () => ['blank' => 'Start from scratch'] + array_map(fn ($t) => $t['name'], config('project_templates')))
                        ->default('blank')->required()->live()
                        ->helperText(fn (Get $get) => 'Included fields: '.implode(', ', ['Title', 'Article publication date', ...array_column(config('project_templates')[$get('template')]['fields'] ?? [], 'label')])),
                    Select::make('reuse')->label('Copy fields from existing projects')->multiple()->searchable()
                        ->options(fn () => array_map(fn ($item) => $item['name'], app(ProjectBuilder::class)->availableFields(auth()->user()))),
                    Repeater::make('custom')->label('Additional fields')->defaultItems(0)->addActionLabel('Add field')
                        ->itemLabel(fn (array $state) => $state['label'] ?? null)->schema(self::fieldSettings())->columns(2),
                ]),
                Step::make('Sources and team')->schema([
                    Select::make('compare')->label('Fields to compare across reports')->multiple()->options(function (Get $get) {
                        $fields = array_merge(config('project_templates')[$get('template')]['fields'] ?? [], $get('custom') ?? []);
                        $available = app(ProjectBuilder::class)->availableFields(auth()->user());
                        foreach ($get('reuse') ?? [] as $key) {
                            if (isset($available[$key])) {
                                $fields[] = $available[$key]['field'];
                            }
                        }

                        return ['title' => 'Title', 'published_at' => 'Publication date'] + collect($fields)->filter(fn ($f) => filled($f['key'] ?? null) && ($f['export'] ?? true))->pluck('label', 'key')->all();
                    }),

                    Select::make('source_batch')->label('Add sources in bulk')->placeholder('Select all or choose a source type')
                        ->searchable()->live()->dehydrated(false)
                        ->options(fn () => ['all' => 'Select all certified sources', 'Source types' => SourceType::whereIn('id',
                            LibrarySource::whereNotNull('certified')->where('suspended', false)->select('source_type_id')
                        )->orderBy('name')->pluck('name', 'id')->all()])
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                            if (blank($state)) {
                                return;
                            }
                            $ids = LibrarySource::whereNotNull('certified')->where('suspended', false)
                                ->when($state !== 'all', fn ($query) => $query->where('source_type_id', $state))
                                ->orderBy('name')->pluck('id');
                            $set('sources', collect($get('sources') ?? [])->concat($ids)->map(fn ($id) => (string) $id)->unique()->values()->all());
                            $set('source_batch', null);
                        }),
                    Select::make('sources')->label('Source library')->multiple()->searchable()->preload()
                        ->extraFieldWrapperAttributes(['class' => 'prism-project-sources'])
                        ->options(function (): array {
                            $groups = ['Certified' => [], 'Awaiting certification' => [], 'Suspended' => []];
                            foreach (LibrarySource::orderBy('name')->get(['id', 'name', 'certified', 'suspended']) as $source) {
                                $status = $source->suspended ? 'Suspended' : ($source->certified ? 'Certified' : 'Awaiting certification');
                                $key = $status === 'Certified' ? $source->id : 'unavailable-'.$source->id;
                                $groups[$status][$key] = $source->name;
                            }

                            return array_filter($groups);
                        })
                        ->disableOptionWhen(fn ($value) => str_starts_with((string) $value, 'unavailable-'))
                        ->live()->helperText(fn (Get $get) => count($get('sources') ?? []).' selected. Add or remove individual sources here.'),
                    Select::make('member_role_id')->label('Project role for assigned team')->options(fn () => ProjectRole::orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => ProjectRole::where('name', 'Editor')->value('id'))->visible(fn (Get $get) => filled($get('members')))->required(),
                    Select::make('members')->live()->label('Assign editors and supervisors')->multiple()->searchable()
                        ->options(fn () => app(ProjectBuilder::class)->team(auth()->user())->orderBy('name')->pluck('name', 'id'))
                        ->helperText('The workspace starts paused. Review its sources and schedule before starting collection.'),
                ]),
                Step::make('Preview')->schema([
                    Text::make(function (Get $get) {
                        $builder = app(ProjectBuilder::class);
                        try {
                            $settings = [];
                            foreach (['name', 'slug', 'starts_on', 'description', 'keywords', 'entry_unit', 'template', 'reuse', 'custom', 'report_unit', 'track_origins', 'compare'] as $key) {
                                $settings[$key] = $get($key);
                            }
                            $definition = $builder->definition(auth()->user(), $settings);
                        } catch (ValidationException $error) {
                            return implode(' ', Arr::flatten($error->errors()));
                        }
                        $fields = collect($definition['fields']);

                        return $definition['name'].' · One record per '.$definition['reporting']['unit'].' · '.$definition['entry_unit']."\nReview fields: ".$fields->pluck('label')->implode(', ')
                            ."\nCSV and API fields: ".$fields->filter(fn ($f) => $f['api'])->pluck('key')->implode(', ');
                    })->extraAttributes(['style' => 'white-space: pre-line']),
                ]),
            ])->action(function (array $data, Action $action) {
                try {
                    $project = app(ProjectBuilder::class)->create(auth()->user(), $data);
                } catch (ValidationException $error) {
                    Notification::make()->danger()->title('Check the project settings')
                        ->body(implode(' ', Arr::flatten($error->errors())))->send();
                    $action->halt();
                }

                return redirect(ProjectResource::workspaceUrl($project));
            });
    }

    private static function slug(?string $value): string
    {
        $slug = Str::slug($value ?? '');
        if ($slug !== '' && (ctype_digit($slug[0]) || strlen($slug) === 1)) {
            $slug = 'project-'.$slug;
        }

        return rtrim(substr($slug, 0, 100), '-');
    }

    private static function fieldSettings(): array
    {
        return [
            TextInput::make('label')->label('Field label')->required(),
            TextInput::make('key')->label('Data key')->required()->distinct()->regex('/^[a-z][a-z0-9_]{0,63}$/')->placeholder('reported_price'),
            TextInput::make('meaning')->label('Instructions for editors')->maxLength(1000)->columnSpanFull(),
            Select::make('type')->options(['text' => 'Short text', 'textarea' => 'Long text', 'number' => 'Number', 'date' => 'Date', 'datetime' => 'Date and time', 'boolean' => 'Yes or no', 'select' => 'Single choice', 'multiselect' => 'Multiple choices', 'url' => 'URL'])->required()->live(),
            TagsInput::make('choices')->live()->required()->visible(fn (Get $get) => in_array($get('type'), ['select', 'multiselect'])),
            TextInput::make('max_length')->label('Maximum length')->integer()->minValue(1)->maxValue(500000)->visible(fn (Get $get) => in_array($get('type'), ['text', 'textarea', 'url'])),
            Toggle::make('integer')->label('Whole numbers only')->visible(fn (Get $get) => $get('type') === 'number'),
            TextInput::make('unit')->placeholder('NGN')->visible(fn (Get $get) => $get('type') === 'number'),
            TextInput::make('min')->label('Minimum')->numeric()->visible(fn (Get $get) => $get('type') === 'number'),
            TextInput::make('max')->label('Maximum')->numeric()->visible(fn (Get $get) => $get('type') === 'number'),
            Toggle::make('collect')->label('Pre-fill from the source')->live(),
            Select::make('map_from')->label('Source value')->placeholder('Matching data key from the source script')
                ->options(fn (Get $get) => match ($get('type')) {
                    'text','textarea' => ['title' => 'Article title', 'author' => 'Author', 'summary' => 'Summary', 'body' => 'Article text'],
                    'datetime' => ['published_at' => 'Article publication time'],
                    'url' => ['source_url' => 'Article URL'],
                    default => [],
                })->visible(fn (Get $get) => $get('collect') && in_array($get('type'), ['text', 'textarea', 'datetime', 'url'])),
            TextInput::make('default_value')->label('Default value')->visible(fn (Get $get) => in_array($get('type'), ['text', 'textarea', 'url', 'number'])),
            Select::make('default_choice')->label('Default choice')->options(fn (Get $get) => collect($get('choices') ?? [])->mapWithKeys(fn ($v) => [$v => $v])->all())->visible(fn (Get $get) => $get('type') === 'select'),
            Select::make('default_multi')->label('Default choices')->multiple()->options(fn (Get $get) => collect($get('choices') ?? [])->mapWithKeys(fn ($v) => [$v => $v])->all())->visible(fn (Get $get) => $get('type') === 'multiselect'),
            Select::make('default_bool')->label('Default answer')->options([1 => 'Yes', 0 => 'No'])->visible(fn (Get $get) => $get('type') === 'boolean'),
            DatePicker::make('default_date')->label('Default date')->visible(fn (Get $get) => $get('type') === 'date'),
            DateTimePicker::make('default_datetime')->label('Default date and time')->visible(fn (Get $get) => $get('type') === 'datetime'),
            Toggle::make('required')->label('Required to publish'),
            Toggle::make('export')->label('Include in CSV and API')->default(true),
        ];
    }
}
