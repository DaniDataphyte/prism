<?php

namespace App\Filament\Resources\Sources;

use App\Filament\Resources\Entries\EntryResource;
use App\Models\Source;
use App\Services\NationManualIntake;
use App\Services\SourceHealth;
use App\Services\SourceManagement;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SourceResource extends Resource
{
    protected static ?string $model = Source::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $navigationLabel = 'Sources';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->recordAction('review')->columns([
            TextColumn::make('name')->searchable(['name', 'editor_name'])->description(fn (Source $record) => match ($record->last_method) {
                'rss' => 'RSS + article pages', 'feed_content' => 'Feed article content', 'html' => 'Website article discovery', 'browser' => 'Browser-rendered pages', default => null
            }),
            TextColumn::make('health')->label('Checks')->badge()->formatStateUsing(fn ($state) => match ($state) {
                'sample-verified' => 'Sample checked','feed-verified' => 'Discovery checked','healthy' => 'Collecting successfully','failed' => 'Needs attention','attention' => 'Partial collection',default => 'Not tested'
            })->color(fn ($state) => match ($state) {
                'sample-verified','feed-verified','healthy' => 'success','failed' => 'danger','attention' => 'warning',default => 'gray'
            }),
            TextColumn::make('is_enabled')->label('Collection')->description(function (Source $record) {
                if (! NationManualIntake::available(Filament::getTenant(), $record)) {
                    return null;
                }
                $last = $record->events()->where('action', 'manual_intake')->first();

                return $last ? 'Last manual submission: '.$last->created_at->copy()->timezone(config('prism.display_timezone'))->format('j M Y') : 'No manual submissions yet';
            })->formatStateUsing(fn (Source $record) => NationManualIntake::available(Filament::getTenant(), $record) && ! $record->is_enabled ? 'Manual intake' : ($record->paused_by_editor ? 'Paused by editor' : ($record->is_enabled ? 'Enabled' : 'Not enabled'))),
            TextColumn::make('last_checked_at')->label('Last checked')->since()->placeholder('Not tested'),
            TextColumn::make('last_error')->label('Needs attention')->formatStateUsing(fn ($state) => $state ? SourceHealth::label($state) : null)->wrap()->placeholder('—'),
        ])->recordActions([
            Action::make('manualIntake')->authorize(fn () => auth()->user()->can('project-sources'))->label('Add report from The Nation')->icon('heroicon-o-document-plus')
                ->visible(fn (Source $record) => NationManualIntake::available(Filament::getTenant(), $record))
                ->schema([
                    TextInput::make('source_url')->label('Article URL')->required()->url()->regex(NationManualIntake::ARTICLE_URL)->maxLength(2048)
                        ->helperText('Paste the original article link from thenationonlineng.net.'),
                    TextInput::make('title')->label('Article headline')->required()->maxLength(255),
                    DatePicker::make('published_at')->label('Article publication date')->required()->minDate(fn () => Filament::getTenant()->starts_on)->maxDate(today()),
                    Textarea::make('summary')->label('Evidence excerpt')->required()->maxLength(2000)->rows(4),
                ])
                ->modalSubmitActionLabel('Open entry')
                ->action(function (Source $record, array $data) {
                    $entry = app(NationManualIntake::class)->submit(Filament::getTenant(), $record, auth()->user(), $data);

                    return redirect(EntryResource::entryUrl($entry));
                }),
            Action::make('review')->authorize(fn () => auth()->user()->can('project-sources'))->label('Review source')->icon('heroicon-o-eye')
                ->modalHeading(fn (Source $record) => $record->name)
                ->modalContent(fn (Source $record) => view('filament.partials.source-review', ['source' => $record]))
                ->fillForm(fn (Source $record) => ['name' => $record->name, 'website_url' => $record->pendingWebsiteCorrection()?->proposed_url ?? $record->url, 'feed_url' => $record->pendingFeedCorrection()?->feed_url ?? ($record->configuration['feed_url'] ?? null), 'editor_notes' => $record->editor_notes])
                ->schema([TextInput::make('name')->label('Outlet display name')->required()->maxLength(255), TextInput::make('website_url')->label('Website URL')->required()->url()->rules(['url:https'])->maxLength(2048)->helperText('A changed website URL is submitted for developer testing.'), TextInput::make('feed_url')->label('Collection feed URL')->required(fn (Source $record) => ! empty($record->configuration['feed_url']))->url()->rules(['url:https'])->maxLength(2048)->helperText('A changed feed is submitted for developer testing before collection uses it.'), Textarea::make('editor_notes')->label('Editorial notes')->maxLength(5000)->rows(3)])
                ->modalSubmitActionLabel('Save details')->action(function (Source $record, array $data) {
                    $correction = app(SourceManagement::class)->review(Filament::getTenant(), $record, auth()->user(), $data);
                    Notification::make()->success()->title($correction ? 'Details saved; URL correction pending' : 'Source details saved')->body($correction ? 'Current URLs stay in use until the developer applies and tests the correction.' : null)->send();
                }),
            ActionGroup::make([
                Action::make('entries')->label('Review collected entries')->icon('heroicon-o-document-text')->url(fn (Source $record) => EntryResource::getUrl('index', ['filters' => ['source_id' => ['value' => $record->id]], 'tab' => 'all'])),
                Action::make('correction')->authorize(fn () => auth()->user()->can('project-sources'))->label('Suggest URL correction')->icon('heroicon-o-pencil-square')->modalDescription('The developer will review and test the correction before changing collection.')
                    ->fillForm(fn (Source $record) => ['proposed_url' => $record->url, 'feed_url' => $record->configuration['feed_url'] ?? null])
                    ->schema([TextInput::make('proposed_url')->label('Correct website URL')->url()->maxLength(2048), TextInput::make('feed_url')->label('Correct feed URL')->url()->maxLength(2048), Textarea::make('notes')->label('What needs correcting?')->required()->maxLength(5000)])
                    ->action(function (Source $record, array $data) {
                        app(SourceManagement::class)->request(Filament::getTenant(), auth()->user(), 'correction', $data, $record);
                        Notification::make()->success()->title('Correction sent for developer review')->send();
                    }),
                Action::make('issue')->authorize(fn () => auth()->user()->can('project-sources') || auth()->user()->can('project-report'))->label('Report source problem')->icon('heroicon-o-flag')->schema([Textarea::make('notes')->label('Describe the problem')->required()->maxLength(5000)])
                    ->action(function (Source $record, array $data) {
                        app(SourceManagement::class)->request(Filament::getTenant(), auth()->user(), 'issue', $data, $record);
                        Notification::make()->success()->title('Source problem recorded')->send();
                    }),
                Action::make('pause')->authorize(fn () => auth()->user()->can('project-sources'))->label('Pause source')->icon('heroicon-o-pause')->color('warning')->visible(fn (Source $record) => ! $record->paused_by_editor)->requiresConfirmation()->modalDescription('Stop new collection from this source. Existing entries remain available for review.')
                    ->action(fn (Source $record) => app(SourceManagement::class)->pause(Filament::getTenant(), $record, auth()->user())),
                Action::make('resume')->authorize(fn () => auth()->user()->can('project-sources'))->label('Resume source')->icon('heroicon-o-play')->visible(fn (Source $record) => $record->paused_by_editor && $record->is_enabled)->requiresConfirmation()
                    ->action(fn (Source $record) => app(SourceManagement::class)->pause(Filament::getTenant(), $record, auth()->user(), false)),
            ])->label('More actions'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSources::route('/')];
    }
}
