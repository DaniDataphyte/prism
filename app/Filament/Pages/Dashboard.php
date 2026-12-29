<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Services\CollectionDispatcher;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;

class Dashboard extends \Filament\Pages\Dashboard
{
    protected static ?string $navigationLabel = 'Overview';

    public function mount(): void
    {
        if (Filament::getTenant()?->slug === 'nedo-election-updates') {
            $this->redirect(ProjectResource::workspaceUrl(Filament::getTenant()));
        }
    }

    public function getTitle(): string
    {
        return Filament::getTenant()->name;
    }

    public function getSubheading(): ?string
    {
        return 'Project workspace · Monitoring from '.Filament::getTenant()->starts_on->copy()->timezone(config('prism.display_timezone'))->format('j F Y');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('review')->label('Review entries')->icon('heroicon-o-inbox')->url(fn () => EntryResource::getUrl('index', ['tab' => 'pending'])),
            Action::make('collect')->authorize(fn () => auth()->user()->can('project-collection'))->label('Collect now')->visible(fn () => Filament::getTenant()->fresh()->is_active)->action(function () {
                $count = app(CollectionDispatcher::class)->dispatch(Filament::getTenant(), auth()->id());
                Notification::make()->success()->title("Queued {$count} source runs")->send();
            }),
            Action::make('pause')->authorize(fn () => auth()->user()->can('project-collection'))->label('Pause collection')->color('warning')->visible(fn () => Filament::getTenant()->fresh()->is_active)->requiresConfirmation()->action(function () {
                Filament::getTenant()->update(['is_active' => false]);
                Notification::make()->success()->title('Collection paused')->send();
            }),
            Action::make('resume')->authorize(fn () => auth()->user()->can('project-collection'))->label('Resume collection')->color('gray')->visible(fn () => ! Filament::getTenant()->fresh()->is_active)->requiresConfirmation()->action(function () {
                $project = Filament::getTenant();
                if (! $project->sources()->where('is_enabled', true)->where('paused_by_editor', false)->exists()) {
                    Notification::make()->warning()->title('No tested sources are enabled')->body('A developer must test and enable at least one source before collection can start.')->send();

                    return;
                }
                $project->update(['is_active' => true]);
                Notification::make()->success()->title('Collection resumed')->send();
            }),
        ];
    }
}
