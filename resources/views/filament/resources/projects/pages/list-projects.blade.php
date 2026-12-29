<x-filament-panels::page>
    <div class="prism-directory">
        <div class="prism-directory-summary" aria-label="Monitoring summary">
            <div><span class="prism-summary-icon"><x-filament::icon icon="heroicon-o-folder" /></span><span><strong>{{ number_format($projectCount) }}</strong> {{ \Illuminate\Support\Str::plural('project', $projectCount) }}</span></div>
            <div><span class="prism-status-dot" aria-hidden="true"></span><span><strong>{{ number_format($activeCount) }}</strong> actively collecting</span></div>
            <div><x-filament::icon icon="heroicon-o-inbox" /><span><strong>{{ number_format($pendingCount) }}</strong> {{ \Illuminate\Support\Str::plural('entry', $pendingCount) }} awaiting review</span></div>
        </div>

        <div class="prism-directory-toolbar">
            <h2>All projects <span>{{ $projects->total() }}</span></h2>
            <div class="prism-project-search">
                <x-filament::icon icon="heroicon-o-magnifying-glass" />
                <label for="prism-project-search" class="fi-sr-only">Search projects</label>
                <input id="prism-project-search" type="search" placeholder="Search projects…" wire:model.live.debounce.300ms="search" maxlength="200" autocomplete="off" />
            </div>
        </div>

        <div class="prism-project-list" wire:loading.class="prism-project-list-loading" wire:target="search">
            @forelse($projects as $project)
                @php
                    $isNedo = $project->slug === \App\Models\NedoSubmission::PROJECT;
                    $active = $isNedo ? $nedoSetting?->scheduled : $project->is_active;
                @endphp
                <article class="prism-project-card"  wire:key="project-{{ $project->id }}">
                    <div class="prism-project-card-heading">
                        <span class="prism-project-card-icon"><img src="{{ $project->getFilamentAvatarUrl() }}" alt="" width="30" height="30"></span>
                        <div class="prism-project-card-title">
                            <h3><a href="{{ \App\Filament\Resources\Projects\ProjectResource::workspaceUrl($project) }}">{{ $project->name }}</a></h3>
                            <p>{{ $isNedo ? ($nedoSetting?->cycle_name ?? 'Select a reporting cycle') : 'Monitoring from '.$project->starts_on->copy()->timezone(config('prism.display_timezone'))->format('j F Y') }}</p>
                        </div>
                        <span @class(['prism-project-status', 'prism-project-status-active' => $active])><span aria-hidden="true"></span>{{ $active ? 'Collecting' : 'Paused' }}</span>
                    </div>
                    <div class="prism-project-card-footer">
                        <dl class="prism-project-card-stats">
                            @if ($isNedo)
                                <div><dt>Submissions</dt><dd>{{ number_format($nedoSubmissions) }}</dd></div>
                                <div><dt>Editorial posts</dt><dd>{{ number_format($nedoPosts) }}</dd></div>
                            @else
                            <div><dt>Sources</dt><dd>{{ number_format($project->sources_count) }}</dd></div>
                            <div><dt>Entries</dt><dd>{{ number_format($project->entries_count) }}</dd></div>
                            <div><dt>Awaiting review</dt><dd @class(['prism-pending-count' => $project->pending_entries_count > 0])>{{ number_format($project->pending_entries_count) }}</dd></div>
                            @endif
                        </dl>
                        <a class="prism-open-project" href="{{ \App\Filament\Resources\Projects\ProjectResource::workspaceUrl($project) }}" aria-label="Open project: {{ $project->name }}">Open project <x-filament::icon icon="heroicon-o-arrow-right" /></a>
                    </div>
                </article>
            @empty
                <div class="prism-directory-empty">
                    <x-filament::icon icon="heroicon-o-folder" />
                    <h3>{{ $search !== '' ? 'No matching projects' : 'No monitoring projects yet' }}</h3>
                    <p>{{ $search !== '' ? 'Try another project name.' : (auth()->user()->canCertifySources() ? 'Choose Create project to set up your first workspace.' : 'Ask a super admin to assign you a project.') }}</p>
                    @if($search !== '')<button type="button" wire:click="$set('search', '')">Clear search</button>@endif
                </div>
            @endforelse
        </div>
        @if($projects->hasPages())
            <x-filament::pagination :paginator="$projects" />
        @endif
    </div>
</x-filament-panels::page>
