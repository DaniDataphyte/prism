<?php

namespace App\Filament\Resources\CollectionRuns;

use App\Models\CollectionRun;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CollectionRunResource extends Resource
{
    protected static ?string $model = CollectionRun::class;

    protected static ?string $tenantRelationshipName = 'runs';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $navigationLabel = 'Collection history';

    protected static ?int $navigationSort = 4;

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
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('id')->label('Run'), TextColumn::make('source.name')->label('Outlet'),
            TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                'completed' => 'success','failed' => 'danger','partial' => 'warning',default => 'gray'
            }),
            TextColumn::make('collected')->label('New / updated'), TextColumn::make('unchanged'), TextColumn::make('skipped'),
            TextColumn::make('started_at')->dateTime('d M H:i')->placeholder('Queued'), TextColumn::make('finished_at')->since()->placeholder('—'),
            TextColumn::make('error')->wrap()->limit(160),
        ])->filters([]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListCollectionRuns::route('/')];
    }
}
