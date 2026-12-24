<?php

namespace App\Filament\Resources\Entries;

use App\Filament\Schemas\ProjectFieldForm;
use App\Filament\Tables\PublicationDay;
use App\Models\Entry;
use App\Services\DailyCollection;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EntryResource extends Resource
{
    protected static ?string $model = Entry::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Review entries';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->allowsProject($record->project, 'review') ?? false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) Filament::getTenant()->entries()->where('status', 'pending')->count();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['project', 'source']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Hidden::make('lock_version'),
            Section::make('Original extraction')->description('Read the captured source alongside your editorial changes.')->schema([
                TextInput::make('outlet')->label('Outlet')->formatStateUsing(fn (?Entry $record) => $record?->source->name)->disabled()->dehydrated(false),
                TextInput::make('source_url')->label('Original article URL')->disabled()->dehydrated(false),
                ...ProjectFieldForm::components(Filament::getTenant(), original: true),
            ]),
            Section::make('Editorial entry')->description(function (?Entry $record) {
                if ($record?->project?->slug === 'election-issues-2027') {
                    return 'Review the suggested fields against the captured article. Confirm the issue topics and edit the draft before approval.';
                }
                $assessment = $record?->incident_assessment;
                if (! $assessment) {
                    return 'Save a draft, then approve when it is ready for publication.';
                }

                return trim($assessment['scope'].' · '.($assessment['reason'] ?? 'Review suggestions against the article').'. '.$assessment['excerpt']);
            })->schema([
                ...ProjectFieldForm::components(Filament::getTenant()),
                Textarea::make('review_notes')->label('Internal review notes')->rows(3)->helperText('Internal notes are excluded from CSV and API responses.'),
            ]),
        ]);
    }

    public static function entryUrl(Entry $entry): string
    {
        return static::getUrl(auth()->user()->can('project-review') ? 'edit' : 'view', ['record' => $entry]);
    }

    public static function table(Table $table): Table
    {
        return $table->recordUrl(fn (Entry $record) => static::entryUrl($record))->defaultGroup(PublicationDay::group(), 'desc')->defaultSort('article_published_at', 'desc')->columns([
            TextColumn::make('title')->description(fn (Entry $record) => $record->incident_assessment['scope'] ?? null)->label('Headline')->searchable()->wrap()->limit(100),
            TextColumn::make('source.name')->label('Outlet')->searchable(),
            TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                'approved' => 'success','rejected' => 'danger',default => 'warning'
            }),
            TextColumn::make('published_at')->label('Live version')->dateTime('d M Y')->placeholder('Not published'),
            TextColumn::make('article_published_at')->label('Article date')->date('d M Y', DailyCollection::ZONE)->sortable(),
            TextColumn::make('collected_at')->since()->sortable(),
        ])->filters([
            SelectFilter::make('source_id')->label('Outlet')->relationship('source', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('project_id', Filament::getTenant()->id)),
            SelectFilter::make('status')->options(['pending' => 'Awaiting review', 'approved' => 'Approved', 'rejected' => 'Rejected']),
        ])->recordActions([
            EditAction::make()->label('Review'),
            ViewAction::make()->visible(fn () => ! auth()->user()->can('project-review')),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListEntries::route('/'), 'view' => Pages\ViewEntry::route('/{record}'), 'edit' => Pages\EditEntry::route('/{record}/edit')];
    }
}
