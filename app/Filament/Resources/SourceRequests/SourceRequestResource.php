<?php

namespace App\Filament\Resources\SourceRequests;

use App\Models\SourceRequest;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SourceRequestResource extends Resource
{
    protected static ?string $model = SourceRequest::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $pluralModelLabel = 'Suggestions & corrections';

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
        return $table->defaultSort('id', 'desc')->recordAction('view')->columns([
            TextColumn::make('name')->label('Source')->searchable(),
            TextColumn::make('kind')->label('Request')->formatStateUsing(fn ($state) => match ($state) {
                'addition' => 'New source','correction' => 'URL correction',default => 'Source problem'
            }),
            TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                'resolved' => 'success','dismissed' => 'gray',default => 'warning'
            }),
            TextColumn::make('user.name')->label('Submitted by')->placeholder('Former editor'),
            TextColumn::make('created_at')->label('Submitted')->since(),
        ])->filters([SelectFilter::make('status')->options(['pending' => 'Awaiting developer review', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed'])])->recordActions([
            Action::make('view')->label('View request')->modalHeading(fn (SourceRequest $record) => $record->name)->modalContent(fn (SourceRequest $record) => view('filament.partials.source-request', ['request' => $record]))->modalSubmitAction(false)->modalCancelActionLabel('Close'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSourceRequests::route('/')];
    }
}
