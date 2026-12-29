<?php

namespace App\Filament\Pages;

use App\Filament\Actions\EditProjectAi;
use App\Models\NedoImportSetting;
use App\Models\NedoPost;
use App\Models\NedoSubmission;
use App\Models\PlatformAiSetting;
use App\Services\EditorialAi;
use App\Services\NedoBuffer;
use App\Services\NedoCardPhotos;
use App\Services\NedoEvidence;
use App\Services\NedoImport;
use App\Services\NedoPartner;
use App\Services\NedoPublishing;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class NedoInbox extends Page
{
    use WithPagination;

    private const PER_PAGE = 30;

    #[Locked]
    public ?int $previewId = null;

    #[Locked]
    public ?int $previewRevision = null;

    #[Locked]
    public array $channelOptions = [];

    public array $channels = [];

    public array $selected = [];

    public function removeCardPhoto(): void
    {
        $this->copy = array_replace($this->copy, ['format' => 'text', 'photo_id' => '', 'alt_text' => '']);
    }

    private function previewPost(): NedoPost
    {
        abort_unless(static::canAccess(), 403);

        return NedoPost::where('project_id', Filament::getTenant()->id)
            ->where('author_id', auth()->id())->findOrFail($this->previewId);
    }

    public function finishDraft(): void
    {
        $this->previewPost();
        $this->finishComposer('Draft saved');
    }

    public function publishPreview(): void
    {
        $post = $this->previewPost();
        $this->validate(['channels' => 'array', 'channels.*' => 'string|distinct']);
        try {
            app(NedoPublishing::class)->publish(Filament::getTenant(), auth()->user(), $post, $this->previewRevision, $this->channels);
        } catch (HttpClientException|\RuntimeException $e) {
            if ($e instanceof HttpExceptionInterface) {
                throw $e;
            }
            throw ValidationException::withMessages(['channels' => 'Publication could not be confirmed. Check channel availability and try again.']);
        }
        $this->finishComposer('Post published');
    }

    private function finishComposer(string $message): void
    {
        $this->reset('previewId', 'previewRevision', 'channelOptions', 'channels', 'selected', 'copy', 'lastSummary', 'lastTemplate', 'beforeRewrite', 'pendingTemplate');
        $this->resetValidation();
        Notification::make()->success()->title($message)->send();
    }

    #[Locked]
    public array $lastTemplate = ['headline' => '', 'caption' => ''];

    #[Locked]
    public ?array $pendingTemplate = null;

    #[Locked]
    public ?array $beforeRewrite = null;

    #[Locked]
    public string $lastSummary = '';

    private function currentText(): array
    {
        return array_intersect_key($this->copy, $this->lastTemplate);
    }

    private function facts(): array
    {
        abort_unless(static::canAccess(), 403);

        return app(NedoEvidence::class)->resolve(Filament::getTenant(), $this->setting()?->cycle_id, $this->selected);
    }

    private function photos(array $keys): array
    {
        abort_unless(static::canAccess(), 403);
        $records = NedoSubmission::where('project_id', Filament::getTenant()->id)
            ->where('cycle_id', $this->setting()?->cycle_id)
            ->whereKey(array_map('intval', $keys))->get();

        return app(NedoCardPhotos::class)->choices($records, $keys);
    }

    public function useCardPhoto(string $key, string $id): void
    {
        $photo = $this->photos([$key])[$id] ?? null;
        if (! $photo) {
            throw ValidationException::withMessages(['photo_id' => 'Choose an image from this reporting cycle.']);
        }
        NedoEvidence::ensureAvailable([$key]);
        if (! in_array($key, $this->selected, true)) {
            $this->selected[] = $key;
            $this->updatedSelected();
        }
        $this->copy = array_replace($this->copy, ['format' => 'card', 'photo_id' => $id,
            'location' => $photo['location'], 'time_label' => $photo['time_label']]);
    }

    public function updatedSelected(): void
    {
        $this->resetValidation();
        if (filled($this->copy['photo_id'] ?? null) && ! isset($this->photos($this->selected)[$this->copy['photo_id']])) {
            $this->copy = array_replace($this->copy, ['photo_id' => '', 'location' => '', 'time_label' => '', 'alt_text' => '']);
        }
        $template = app(NedoEvidence::class)->compose($this->facts());
        $keepEditedSummary = count($this->selected) > 1 && ($this->copy['card_summary'] ?? '') !== $this->lastSummary;
        if (! $keepEditedSummary) {
            $this->copy['card_summary'] = $template['card_summary'];
        }
        $this->lastSummary = $template['card_summary'];
        $this->beforeRewrite = null;
        if (! $keepEditedSummary && $this->currentText() === $this->lastTemplate) {
            $this->copy = array_replace($this->copy, array_intersect_key($template, $this->lastTemplate));
            $this->pendingTemplate = null;
        } else {
            $this->pendingTemplate = $template;
        }
        $this->lastTemplate = array_intersect_key($template, $this->lastTemplate);
    }

    public function applyTemplate(): void
    {
        if ($this->pendingTemplate !== null) {
            $this->copy = array_replace($this->copy, $this->pendingTemplate);
            $this->pendingTemplate = null;
        }
    }

    public function writeWithAi(): void
    {
        $this->resetValidation();
        $facts = $this->facts();
        NedoEvidence::ensureAvailable(array_keys($facts));
        $current = $this->currentText();
        if (count($facts) > 1) {
            $current['card_summary'] = $this->copy['card_summary'] ?? '';
        }
        $next = app(EditorialAi::class)->rewrite(Filament::getTenant(), $facts, $current);
        $this->beforeRewrite = $current;
        $this->copy = array_replace($this->copy, $next);
        $this->dispatch('caption-rewritten');
        $this->pendingTemplate = null;
    }

    public function undoRewrite(): void
    {
        if ($this->beforeRewrite !== null) {
            $this->copy = array_replace($this->copy, $this->beforeRewrite);
            $this->beforeRewrite = null;
        }
    }

    public array $filters = [
        'state' => '', 'lga' => '', 'ward' => '', 'phase' => '',
        'question' => '', 'incidentPhase' => '', 'incidentType' => '',
    ];

    public string $updateSearch = '';

    public string $incidentSearch = '';

    public array $copy = ['headline' => '', 'caption' => '', 'card_summary' => '', 'format' => 'text', 'category' => '', 'location' => '', 'time_label' => '', 'alt_text' => '', 'photo_id' => ''];

    public function updatedFilters(mixed $value, string $key): void
    {
        $children = [
            'state' => ['lga', 'ward'], 'lga' => ['ward'],
            'phase' => ['question'], 'incidentPhase' => ['incidentType'],
        ];

        foreach ($children[$key] ?? [] as $child) {
            $this->filters[$child] = '';
        }
        if (in_array($key, ['state', 'lga', 'ward'])) {
            $this->filters['question'] = $this->filters['incidentType'] = '';
        }
        if (! in_array($key, ['incidentPhase', 'incidentType'])) {
            $this->resetPage('updatesPage');
        }
        if (! in_array($key, ['phase', 'question'])) {
            $this->resetPage('incidentsPage');
        }
    }

    public function updatedUpdateSearch(): void
    {
        $this->resetPage('updatesPage');
    }

    public function updatedIncidentSearch(): void
    {
        $this->resetPage('incidentsPage');
    }

    protected static ?string $title = 'Observer inbox';

    protected static ?string $slug = 'observer-inbox';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-inbox';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.nedo-inbox';

    public static function canAccess(): bool
    {
        $project = Filament::getTenant();

        return $project?->slug === NedoSubmission::PROJECT && auth()->user()?->allowsProject($project, 'review');
    }

    public function getSubheading(): ?string
    {
        $setting = $this->setting();
        if (! $setting) {
            return 'Select the NEDO reporting cycle to start importing submissions.';
        }
        $counts = $setting->last_counts;
        $parts = array_filter([$setting->cycle_name, $setting->election_name, $setting->scheduled ? "Every {$setting->interval_minutes} minutes" : 'Manual import',
            $setting->last_success_at ? 'Last completed '.$setting->last_success_at->diffForHumans() : 'Awaiting first import',
            $counts ? "{$counts['update']} new updates, {$counts['incident']} new incidents, {$counts['existing']} previously imported" : null, $setting->last_error]);

        return implode(' · ', $parts);
    }

    private function setting(): ?NedoImportSetting
    {
        return NedoImportSetting::where('project_id', Filament::getTenant()->id)->first();
    }

    private function catalogue(string $resource, ?int $cycleId = null): array
    {
        try {
            return Cache::remember('nedo:catalogue:'.hash('sha256', config('nedo_import.base_url').'|'.config('nedo_import.token')).":{$resource}:{$cycleId}", 300, fn () => collect(app(NedoPartner::class)->records($resource, $cycleId ? ['election_cycle_id' => $cycleId] : []))
                ->when($resource === 'elections', fn ($rows) => $rows->filter(fn ($row) => in_array($cycleId, $row['election_cycle_ids'] ?? [])))
                ->pluck('name', 'id')->all());
        } catch (\RuntimeException $error) {
            Notification::make()->danger()->title('Could not load the NEDO catalogue')->body($error->getMessage())->send();

            return [];
        }
    }

    protected function getHeaderActions(): array
    {
        $project = Filament::getTenant();

        return [
            EditProjectAi::make(),
            Action::make('settings')->label('Import settings')->authorize(fn () => auth()->user()->canCertifySources() && auth()->user()->canAccessTenant($project))
                ->fillForm(fn () => $this->setting()?->only(['cycle_id', 'election_id', 'interval_minutes', 'scheduled']) ?? ['interval_minutes' => 60, 'scheduled' => false])
                ->schema([
                    Select::make('cycle_id')->label('Reporting cycle')->options(fn () => $this->catalogue('cycles'))->required()->live()->searchable()->afterStateUpdated(fn (Set $set) => $set('election_id', null)),
                    Select::make('election_id')->label('Election context')->options(fn (Get $get) => $get('cycle_id') ? $this->catalogue('elections', (int) $get('cycle_id')) : [])->searchable()
                        ->helperText('Observer updates apply to the reporting cycle. Some submissions have no individual election ID.'),
                    TextInput::make('interval_minutes')->label('Import interval (minutes)')->integer()->minValue(5)->maxValue(10080)->required(),
                    Toggle::make('scheduled')->label('Enable scheduled imports'),
                ])->action(function (array $data) use ($project) {
                    $previousCycle = $this->setting()?->cycle_id;
                    app(NedoImport::class)->configure($project, auth()->user(), $data);
                    if ((int) $data['cycle_id'] !== (int) $previousCycle) {
                        $this->reset('selected', 'copy', 'lastTemplate', 'pendingTemplate', 'beforeRewrite');
                    }
                    $this->resetPage('updatesPage');
                    $this->resetPage('incidentsPage');
                    Notification::make()->success()->title('Import settings saved')->send();
                }),
            Action::make('import')->label('Import now')->authorize(fn () => auth()->user()->allowsProject($project, 'collection'))
                ->visible(fn () => $this->setting() !== null)->action(function () use ($project) {
                    try {
                        $counts = app(NedoImport::class)->collect($project);
                        Notification::make()->success()->title('NEDO import complete')->body("{$counts['update']} new updates and {$counts['incident']} new incidents.")->send();
                    } catch (\RuntimeException $error) {
                        Notification::make()->danger()->title('Import could not finish')->body($error->getMessage())->send();
                    }
                }),
        ];
    }

    protected function getViewData(): array
    {
        $scope = NedoSubmission::where('project_id', Filament::getTenant()->id)->where('cycle_id', $this->setting()?->cycle_id);
        $options = array_fill_keys(array_keys($this->filters), []);
        $groups = [];
        $incidents = [];
        foreach ((clone $scope)->latest('submitted_at')->orderByDesc('id')->cursor() as $row) {
            foreach (['state' => 'state', 'lga' => 'lga', 'ward' => 'registration_area'] as $filter => $field) {
                $place = $row->placeName($field);
                if (filled($place)) {
                    $options[$filter][$place] = $place;
                }
                if ($this->filters[$filter] !== '' && $this->filters[$filter] !== $place) {
                    continue 2;
                }
            }

            $incident = $row->kind === 'incident';
            $phaseKey = $incident ? 'incidentPhase' : 'phase';
            $phase = $incident ? data_get($row->payload, 'phase') : $row->category;
            if (filled($phase)) {
                $options[$phaseKey][$phase] = NedoSubmission::CATEGORIES[$phase] ?? $phase;
            }
            if ($this->filters[$phaseKey] !== '' && $this->filters[$phaseKey] !== $phase) {
                continue;
            }
            $searchText = $row->summary.' '.$row->location.' '.$row->placeName('polling_unit');
            if ($incident) {
                $type = data_get($row->payload, 'incidence_details.type_label') ?: data_get($row->payload, 'incidence_details.category');
                if (filled($type)) {
                    $options['incidentType'][$type] = $type;
                }
                if (($this->filters['incidentType'] === '' || $type === $this->filters['incidentType'])
                    && mb_stripos($searchText.' '.$type, trim($this->incidentSearch)) !== false) {
                    $incidents[] = $row;
                }

                continue;
            }

            $questions = data_get($row->payload, 'questionnaire.questions') ?? [];
            foreach ($questions as $q) {
                $title = $q['title'] ?? $q['wording'] ?? 'Question';
                $options['question'][$title] = $title;
            }
            $key = $row->questionnaireLocationKey();
            $groups[$key] ??= ['row' => $row, 'reports' => [], 'answers' => [], 'total' => count($questions), 'matches' => false];
            $answers = $row->answeredQuestions();
            $groups[$key]['answers'] += $answers;
            $groups[$key]['reports'][] = $row;
            $titles = array_column($answers, 'title');
            if (($this->filters['question'] === '' || in_array($this->filters['question'], $titles, true))
                && mb_stripos($searchText.' '.implode(' ', $titles), trim($this->updateSearch)) !== false) {
                $groups[$key]['matches'] = true;
            }
        }

        foreach ($options as &$values) {
            natcasesort($values);
        }
        unset($values);

        $paginate = function (array $items, string $name) {
            $page = min(max(1, $this->getPage($name)), max(1, (int) ceil(count($items) / self::PER_PAGE)));

            return new LengthAwarePaginator(array_slice(array_values($items), ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($items), self::PER_PAGE, $page, ['pageName' => $name]);
        };

        $updates = $paginate(array_filter($groups, fn ($group) => $group['matches']), 'updatesPage');
        $incidentPage = $paginate($incidents, 'incidentsPage');
        $keys = $this->selected;
        foreach ($updates as $group) {
            foreach ($group['reports'] as $report) {
                foreach (array_keys($report->answeredQuestions()) as $index) {
                    $keys[] = NedoEvidence::key($report, $index);
                }
            }
        }
        foreach ($incidentPage as $incident) {
            $keys[] = NedoEvidence::key($incident);
        }

        return [
            'previewPost' => $this->previewId ? $this->previewPost() : null,
            'photos' => $this->copy['format'] === 'card' ? $this->photos($this->selected) : [],
            'used' => NedoEvidence::used($keys),
            'aiReady' => PlatformAiSetting::active() !== null,
            'options' => $options,
            'updates' => $updates,
            'incidents' => $incidentPage,
            'evidence' => $this->facts(),
        ];
    }

    public function saveDraft(): void
    {
        $firstPreview = $this->previewId === null;
        $project = Filament::getTenant();
        abort_unless($project && static::canAccess(), 403);
        $this->validate(['selected' => 'required|array|min:1|max:100']);
        $facts = $this->facts();
        $ids = array_unique(array_map('intval', array_keys($facts)));
        $data = $this->copy;
        if (blank($data['category'] ?? null)) {
            $data['category'] = reset($facts)['phase'];
        }
        $post = DB::transaction(function () use ($project, $ids, $data) {
            $service = app(NedoPublishing::class);
            if ($this->previewId === null) {
                $post = $service->draft($project, auth()->user(), $ids, $this->selected)->refresh();
            } else {
                $post = $this->previewPost();
                NedoEvidence::ensureAvailable($this->selected);
                $post->submission_ids = array_values($ids);
                $post->evidence_keys = $this->selected;
                if ($post->photo_id && $post->isDirty('evidence_keys') && ! isset($this->photos($this->selected)[$post->photo_id])) {
                    $post->photo_id = $post->photo_jpeg = null;
                }
            }
            $service->save($project, auth()->user(), $post, $this->previewRevision ?? $post->revision, $data);

            return $post->refresh();
        });

        $this->previewId = $post->id;
        $this->previewRevision = $post->revision;
        if (auth()->user()->allowsProject($project, 'publish')) {
            try {
                $this->channelOptions = app(NedoBuffer::class)->channels();
                $available = array_map('strval', array_keys($this->channelOptions));
                $this->channels = $firstPreview ? $available : array_values(array_intersect($this->channels, $available));
            } catch (\Throwable) {
                Notification::make()->warning()->title('Buffer channels are unavailable')->send();
            }
        }
    }
}
