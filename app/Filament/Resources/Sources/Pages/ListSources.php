<?php

namespace App\Filament\Resources\Sources\Pages;

use App\Filament\Access\SourceLibraryPage;
use App\Filament\Resources\SourceRequests\SourceRequestResource;
use App\Filament\Resources\Sources\SourceResource;
use App\Models\LibrarySource;
use App\Services\SourceLibrary;
use App\Services\SourceManagement;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\DB;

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
            Action::make('library')->label('Choose library sources')->authorize(fn () => auth()->user()->canCertifySources())
                ->schema([Select::make('sources')->label('Certified sources')->multiple()->searchable()->required()
                    ->options(fn () => LibrarySource::whereNotNull('certified')->where('suspended', false)->orderBy('name')->pluck('name', 'id'))])
                ->action(function (array $data) {
                    DB::transaction(function () use ($data) {
                        foreach ($data['sources'] as $id) {
                            app(SourceLibrary::class)->attach(LibrarySource::findOrFail($id), Filament::getTenant(), auth()->user());
                        }
                    });
                    Notification::make()->success()->title('Sources assigned')->send();
                }),
            Action::make('openLibrary')->label('Source library')->visible(fn () => auth()->user()->canSubmitSources())
                ->url(fn () => SourceLibraryPage::getUrl(panel: 'admin', tenant: null)),
            Action::make('add')->authorize(fn () => auth()->user()->can('project-sources'))->label('Suggest source for project')->icon('heroicon-o-plus')->modalHeading('Suggest a source')->modalDescription('Submit an outlet for this project. It will only start collecting after the developer configures and tests it.')
                ->schema([TextInput::make('name')->label('Outlet name')->required()->maxLength(255), TextInput::make('proposed_url')->label('Website URL')->required()->url()->maxLength(2048), TextInput::make('feed_url')->label('Feed URL, if known')->url()->maxLength(2048), Textarea::make('notes')->label('Why should this source be included?')->required()->maxLength(5000)])
                ->action(function (array $data) {
                    app(SourceManagement::class)->request(Filament::getTenant(), auth()->user(), 'addition', $data);
                    Notification::make()->success()->title('Source suggested')->body('It is waiting for developer configuration and testing.')->send();
                }),
        ];
    }
}
