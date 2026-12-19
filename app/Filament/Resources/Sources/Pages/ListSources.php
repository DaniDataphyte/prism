<?php

namespace App\Filament\Resources\Sources\Pages;

use App\Filament\Resources\SourceRequests\SourceRequestResource;
use App\Filament\Resources\Sources\SourceResource;
use App\Services\SourceManagement;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListSources extends ListRecords
{
    protected static string $resource = SourceResource::class;

    public function getSubheading(): ?string
    {
        return 'Review source details, suggest additions or corrections, and control collection.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('requests')->label(fn () => 'Suggestions & corrections ('.Filament::getTenant()->sourceRequests()->where('status', 'pending')->count().')')->color('gray')->url(fn () => SourceRequestResource::getUrl()),
            Action::make('add')->authorize(fn () => auth()->user()->can('project-sources'))->label('Add source')->icon('heroicon-o-plus')->modalHeading('Suggest a source')->modalDescription('Submit an outlet for this project. It will only start collecting after the developer configures and tests it.')
                ->schema([TextInput::make('name')->label('Outlet name')->required()->maxLength(255), TextInput::make('proposed_url')->label('Website URL')->required()->url()->maxLength(2048), TextInput::make('feed_url')->label('Feed URL, if known')->url()->maxLength(2048), Textarea::make('notes')->label('Why should this source be included?')->required()->maxLength(5000)])
                ->action(function (array $data) {
                    app(SourceManagement::class)->request(Filament::getTenant(), auth()->user(), 'addition', $data);
                    Notification::make()->success()->title('Source suggested')->body('It is waiting for developer configuration and testing.')->send();
                }),
        ];
    }
}
