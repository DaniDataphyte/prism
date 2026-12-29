<?php

namespace App\Filament\Pages;

use App\Models\NedoDelivery;
use App\Services\NedoBuffer;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class BufferDeliveries extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Buffer deliveries';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.access-table';

    public static function canAccess(): bool
    {
        return NedoPosts::canAccess();
    }

    public function table(Table $table): Table
    {
        return $table->query(NedoDelivery::whereHas('post', fn ($q) => $q->where('project_id', Filament::getTenant()->id))
            ->with('post:id,headline,caption'))
            ->defaultSort('id', 'desc')->poll('30s')
            ->columns([
                TextColumn::make('post.headline')->label('Post')->description(fn (NedoDelivery $record) => Str::limit($record->post->caption, 140))->wrap()->searchable()
                    ->url(fn (NedoDelivery $record) => NedoPosts::getUrl(parameters: ['tableAction' => 'preview', 'tableActionRecord' => $record->nedo_post_id])),
                TextColumn::make('channel_name')->label('Channel')->searchable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => ucfirst(str_replace('_', ' ', $state))),
                TextColumn::make('remote_status')->label('Buffer state')->placeholder('—'),
                TextColumn::make('detail')->label('Details')->wrap(),
                TextColumn::make('updated_at')->label('Last updated')->dateTime(),
            ])->emptyStateHeading('No Buffer deliveries yet')
            ->emptyStateDescription('Posts appear here when a publisher chooses a Buffer channel.')
            ->recordActions([
                Action::make('retry')->authorize(fn () => auth()->user()->can('project-publish'))
                    ->visible(fn (NedoDelivery $record) => in_array($record->status, ['failed', 'unconfirmed'], true) && in_array($record->channel_id, config('buffer.channels'), true))
                    ->requiresConfirmation()->modalDescription('Confirm in Buffer that this post has not been sent or scheduled before retrying.')
                    ->action(fn (NedoDelivery $record) => NedoDelivery::whereKey($record)->whereIn('status', ['failed', 'unconfirmed'])->whereIn('channel_id', config('buffer.channels'))
                        ->update(['status' => 'queued', 'detail' => null, 'external_id' => null, 'remote_status' => null])),
                Action::make('cancel')->label('Cancel delivery')->authorize(fn () => auth()->user()->can('project-publish'))
                    ->visible(fn (NedoDelivery $record) => (! $record->external_id && in_array($record->status, ['queued', 'failed'], true)) || $record->canCancelRemotely())
                    ->requiresConfirmation()->modalDescription('Cancel delivery to this channel? The approved PRISM post remains available.')
                    ->action(fn (NedoDelivery $record) => app(NedoBuffer::class)->cancel($record)),
            ]);
    }
}
