<?php

namespace App\Filament\Pages;

use App\Models\NedoPost;
use App\Models\NedoSubmission;
use App\Models\ProjectRole;
use App\Services\NedoBuffer;
use App\Services\NedoCardPhotos;
use App\Services\NedoPublishing;
use App\Services\ProjectBuilder;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class NedoPosts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Editorial posts';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.access-table';

    public static function canAccess(): bool
    {
        $project = Filament::getTenant();

        return $project?->slug === 'nedo-election-updates' && auth()->user()?->canAccessTenant($project);
    }

    public function getSubheading(): ?string
    {
        return 'Approved posts are available through the public posts API.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('feed')->label('Public posts API')->url(route('nedo.posts'))->openUrlInNewTab(),
            Action::make('team')->label('Assign team member')->authorize(fn () => auth()->user()->canCertifySources())
                ->schema([Select::make('member')->options(fn () => app(ProjectBuilder::class)->team(auth()->user())->orderBy('name')->pluck('name', 'id'))->required()->searchable(),
                    Select::make('role')->label('Workspace role')->options(fn () => ProjectRole::orderBy('name')->pluck('name', 'id'))->required()])
                ->action(function (array $data) {
                    $member = app(ProjectBuilder::class)->team(auth()->user())->findOrFail($data['member']);
                    $role = ProjectRole::findOrFail($data['role']);
                    $member->projects()->syncWithoutDetaching([Filament::getTenant()->id => ['project_role_id' => $role->id]]);
                }),
        ];
    }

    private function channelOptions(): array
    {
        try {
            return app(NedoBuffer::class)->channels();
        } catch (\Throwable) {
            Notification::make()->warning()->title('Buffer channels are unavailable')->body('Check the Buffer connection or publish to the API only.')->send();

            return [];
        }
    }

    private function photos(NedoPost $post): array
    {
        $records = NedoSubmission::where('project_id', $post->project_id)->whereKey($post->submission_ids)->get();

        return app(NedoCardPhotos::class)->choices($records, $post->evidence_keys);
    }

    private function preview(NedoPost $post)
    {
        $sources = auth()->user()->can('project-review')
            ? NedoSubmission::where('project_id', $post->project_id)->whereKey($post->submission_ids)->get()
            : collect();

        return view('filament.nedo.preview', ['post' => $post, 'sources' => $sources]);
    }

    public function table(Table $table): Table
    {
        return $table->query(NedoPost::where('project_id', Filament::getTenant()->id)->with('deliveries'))->defaultSort('id', 'desc')
            ->columns([TextColumn::make('headline')->placeholder('Untitled draft')->searchable()->wrap(),
                TextColumn::make('published_at')->label('Publication')->dateTime()->placeholder('Draft'),
                TextColumn::make('deliveries.status')->label('Distribution')->listWithLineBreaks()->placeholder('—')])
            ->recordActions([
                Action::make('edit')->label('Compose')->authorize(fn () => auth()->user()->can('project-review'))->visible(fn (NedoPost $record) => ! $record->published_at)
                    ->modalContent(fn (NedoPost $record) => view('filament.nedo.sources', ['post' => $record, 'sources' => NedoSubmission::where('project_id', $record->project_id)->whereKey($record->submission_ids)->get()]))
                    ->fillForm(fn (NedoPost $record) => ['card_summary' => $record->card_summary ?? $record->caption] + $record->only(['headline', 'caption', 'card_summary', 'category', 'format', 'location', 'time_label', 'alt_text', 'photo_id', 'revision']))
                    ->schema([Hidden::make('revision'), Select::make('category')->options(NedoPost::CATEGORIES)->required(),
                        TextInput::make('headline')->live(onBlur: true)->afterStateUpdated(function ($state, $old, Get $get, Set $set) {
                            if (blank($get('alt_text')) || $get('alt_text') === $old) {
                                $set('alt_text', $state);
                            }
                        })->required()->maxLength(180), Textarea::make('caption')->label('Supporting caption')->rows(5)->required()->maxLength(12000),
                        Select::make('format')->options(['text' => 'Text only', 'card' => 'Card + caption'])->live()->afterStateUpdated(function ($state, Get $get, Set $set) {
                            if ($state === 'card' && blank($get('alt_text'))) {
                                $set('alt_text', $get('headline'));
                            }
                        })->required(),
                        Textarea::make('card_summary')->label('Card summary')->visible(fn (Get $get, NedoPost $record) => $record->hasMultipleEvidence() && $get('format') === 'card')->required()->maxLength(2000),
                        Select::make('photo_id')->label('Card image')->visible(fn (Get $get) => $get('format') === 'card')->required()->live()
                            ->options(fn (NedoPost $record) => collect($this->photos($record))->map(fn ($photo) => $photo['label'])->all() + ($record->photo_id ? [$record->photo_id => 'Saved card image'] : []))
                            ->afterStateUpdated(function ($state, NedoPost $record, Set $set) {
                                if ($photo = $this->photos($record)[$state] ?? null) {
                                    $set('location', $photo['location']);
                                    $set('time_label', $photo['time_label']);
                                }
                            }),
                        TextInput::make('location')->label('Location for publication')->maxLength(120),
                        TextInput::make('time_label')->label('Observation time for publication')->placeholder('27 December 2026, 10:30 WAT')->maxLength(80),
                        Textarea::make('alt_text')->label('Card alt text')->placeholder(fn (Get $get) => $get('headline'))->visible(fn (Get $get) => $get('format') === 'card')->maxLength(1000)])
                    ->action(fn (NedoPost $record, array $data) => app(NedoPublishing::class)->save(Filament::getTenant(), auth()->user(), $record, (int) $data['revision'], $data)),
                Action::make('preview')->label('Preview')->modalContent(fn (NedoPost $record) => $this->preview($record))->modalSubmitAction(false),
                Action::make('publish')->label('Approve and publish')->authorize(fn () => auth()->user()->can('project-publish'))
                    ->visible(fn (NedoPost $record) => ! $record->published_at && filled($record->caption))
                    ->modalContent(fn (NedoPost $record) => $this->preview($record))
                    ->fillForm(fn (NedoPost $record) => ['revision' => $record->revision])
                    ->schema([Hidden::make('revision'), Select::make('channels')->label('Send to Buffer channels')->multiple()->searchable()
                        ->options(fn () => $this->channelOptions())->helperText(fn () => config('buffer.key') && config('buffer.organization') && config('buffer.channels') ? 'Leave empty to publish only to the public API.' : 'Buffer is not connected. This post can be published to the public API.')])
                    ->action(fn (NedoPost $record, array $data) => app(NedoPublishing::class)->publish(Filament::getTenant(), auth()->user(), $record, (int) $data['revision'], $data['channels'] ?? [])),
                Action::make('retry')->label('Retry channel')->authorize(fn () => auth()->user()->can('project-publish'))
                    ->visible(fn (NedoPost $record) => $record->deliveries->whereIn('status', ['failed', 'unconfirmed'])->whereIn('channel_id', config('buffer.channels'))->isNotEmpty())
                    ->modalDescription('Check the selected channel in Buffer first. Retry only after confirming the post was not published or queued there.')
                    ->schema([Select::make('delivery')->label('Channel')->required()->options(fn (NedoPost $record) => $record->deliveries->whereIn('status', ['failed', 'unconfirmed'])->whereIn('channel_id', config('buffer.channels'))->pluck('channel_name', 'id'))])
                    ->action(fn (NedoPost $record, array $data) => $record->deliveries()->whereKey($data['delivery'])->whereIn('channel_id', config('buffer.channels'))->whereIn('status', ['failed', 'unconfirmed'])->update(['status' => 'queued', 'detail' => null, 'external_id' => null, 'remote_status' => null])),
            ]);
    }
}
