<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Actions\CreateProject;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Entry;
use App\Models\NedoImportSetting;
use App\Models\NedoPost;
use App\Models\NedoSubmission;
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
            Action::make('platformAi')->label('Platform AI settings')
                ->visible(fn () => \App\Filament\Access\PlatformAi::canAccess())
                ->url(fn () => \App\Filament\Access\PlatformAi::getUrl(panel: 'admin')),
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
        $projects = ProjectResource::getEloquentQuery()->withCount(['sources', 'entries'])
            ->when(trim($this->search) !== '', fn ($query) => $query->where('name', 'like', '%'.trim($this->search).'%'))
            ->orderBy('name')->paginate(12);
        $nedo = $projects->firstWhere('slug', NedoSubmission::PROJECT);
        $setting = $nedo ? NedoImportSetting::where('project_id', $nedo->id)->first() : null;

        return [
            'projects' => $projects,
            'nedoSetting' => $setting,
            'nedoSubmissions' => $setting ? NedoSubmission::where('project_id', $nedo->id)->where('cycle_id', $setting->cycle_id)->count() : 0,
            'nedoPosts' => $nedo ? NedoPost::where('project_id', $nedo->id)->count() : 0,
            'projectCount' => auth()->user()->visibleProjects()->count(),
            'activeCount' => auth()->user()->visibleProjects()->where('slug', '!=', NedoSubmission::PROJECT)->where('is_active', true)->count() + NedoImportSetting::whereIn('project_id', auth()->user()->visibleProjects()->select('id'))->where('scheduled', true)->count(),
            'pendingCount' => Entry::whereIn('project_id', auth()->user()->visibleProjects()->select('id'))->where('status', 'pending')->count(),
        ];
    }
}
