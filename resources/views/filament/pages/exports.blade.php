<x-filament-panels::page>
    @php($project = \Filament\Facades\Filament::getTenant())
    @if(auth()->user()->role !== 'supervisor')
    <x-filament::section heading="Download all entries">
        <div class="space-y-4">
            <p>{{ $project->entries()->count() }} working entries. Filter review_status and publication_status in Excel to see which entries await review and which have a published version.</p>
            <x-filament::button tag="a" :href="route('projects.export', [$project, 'scope' => 'all'])" icon="heroicon-o-arrow-down-tray">Download all entries CSV</x-filament::button>
        </div>
    </x-filament::section>
    @endif
    <x-filament::section heading="Download approved entries">
        <div class="space-y-4">
            <p>{{ $project->entries()->whereNotNull('published_payload')->count() }} published entries are available. Drafts and internal review notes are excluded.</p>
            <x-filament::button tag="a" :href="route('projects.export', $project)" icon="heroicon-o-arrow-down-tray">Download CSV</x-filament::button>
        </div>
    </x-filament::section>
    <x-filament::section heading="Use this project's API">
        <div class="space-y-4">
            <p>Use a project API token in the Authorization bearer header to access approved entries.</p>
            <code class="block break-all text-sm">{{ url('/api/v1/projects/'.$project->slug.'/entries') }}</code>
            <p>For working entries, use a token with editorial access and append <code>?scope=all</code>. You can filter by <code>review_status</code> and <code>publication_status</code>, for example <code>?scope=all&amp;review_status=pending&amp;publication_status=unpublished</code>. Sort with <code>sort=review_status</code> or <code>sort=publication_status</code>.</p>
            @if(auth()->user()->role === 'admin')
                <x-filament::button tag="a" :href="\App\Filament\Resources\ApiCredentials\ApiCredentialResource::getUrl()" color="gray" icon="heroicon-o-key">Manage project API access</x-filament::button>
            @else
                <p class="text-sm text-gray-500">Ask an administrator to issue an API token for this project.</p>
            @endif
        </div>
    </x-filament::section>
</x-filament-panels::page>
