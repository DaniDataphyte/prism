<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Actions\CreateProject;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Entry;
use App\Services\CollectionSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Page;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class ListProjects extends Page
{
    use WithPagination;

    protected static string $resource = ProjectResource::class;

    protected string $view = 'filament.resources.projects.pages.list-projects';

    #[Url(as: 'q')]
    public string $search = '';

    public function getHeading(): string
    {
        return 'Monitoring projects';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getSubheading(): ?string
    {
        return 'Choose a workspace to review entries, manage collection, and publish approved data.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateProject::action(),
            Action::make('collectionSettings')->label('Collection settings')
                ->visible(fn () => auth()->user()?->role === 'admin')
                ->fillForm(fn () => ['refresh_minutes' => CollectionSettings::interval()])
                ->schema([
                    TextInput::make('refresh_minutes')
                        ->label('Application refresh interval (minutes)')->integer()->minValue(1)->maxValue(525600)
                        ->placeholder('Use project intervals')
                        ->helperText('Applies to every active project. Clear the field to use each project’s saved interval.'),
                ])
                ->action(function (array $data) {
                    abort_unless(auth()->user()?->role === 'admin', 403);
                    CollectionSettings::setInterval(filled($data['refresh_minutes'] ?? null) ? (int) $data['refresh_minutes'] : null);
                })->successNotificationTitle('Collection settings saved'),
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    protected function getViewData(): array
    {
        return [
            'projects' => ProjectResource::getEloquentQuery()
                ->withCount(['sources', 'entries'])
                ->when(trim($this->search) !== '', fn ($query) => $query->where('name', 'like', '%'.trim($this->search).'%'))
                ->orderBy('name')->paginate(12),
            'projectCount' => auth()->user()->visibleProjects()->count(),
            'activeCount' => auth()->user()->visibleProjects()->where('is_active', true)->count(),
            'pendingCount' => Entry::whereIn('project_id', auth()->user()->visibleProjects()->select('id'))->where('status', 'pending')->count(),
        ];
    }
}
