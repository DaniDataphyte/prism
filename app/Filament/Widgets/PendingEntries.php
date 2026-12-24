<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\CollectionCoverage;
use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Tables\PublicationDay;
use App\Models\Entry;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class PendingEntries extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    protected static ?string $heading = 'Your review queue';

    public function table(Table $table): Table
    {
        return $table->query(Entry::with('source')->where('project_id', Filament::getTenant()->id)->where('status', 'pending'))
            ->headerActions([Action::make('coverage')->label('Check daily coverage')->url(CollectionCoverage::getUrl())])
            ->paginationMode(PaginationMode::Default)
            ->defaultGroup(PublicationDay::group(), 'desc')
            ->defaultSort('article_published_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Headline')->wrap()->limit(110),
                TextColumn::make('source.name')->label('Outlet'),
                TextColumn::make('collected_at')->label('Collected')->since(),
            ])->recordActions([Action::make('review')->label(fn () => auth()->user()->can('project-review') ? 'Review entry' : 'View entry')->url(fn (Entry $record) => EntryResource::entryUrl($record))])
            ->emptyStateHeading('Your review queue is clear')->emptyStateDescription('Collected entries for this project will appear here. Check Sources to prepare collection.')->emptyStateIcon('heroicon-o-inbox')->defaultPaginationPageOption(5)->paginationPageOptions([5, 10, 25]);
    }
}
