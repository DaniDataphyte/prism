<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Entry;
use App\Models\Project;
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
            'projectCount' => Project::count(),
            'activeCount' => Project::where('is_active', true)->count(),
            'pendingCount' => Entry::where('status', 'pending')->count(),
        ];
    }
}
