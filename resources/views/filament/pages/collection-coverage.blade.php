<x-filament-panels::page>
    @php
        $project = \Filament\Facades\Filament::getTenant()->fresh();
        $sources = $project->sources()->orderBy('name')->get();
        $pending = $project->runs()->whereIn('status', ['waiting','queued','running'])->get(['source_id','kind','status'])->groupBy('source_id');
        $archiveTurnsBySource = $sources->map(function ($source) {
            $progress = $source->archive_progress ?? [];
            $pages = count($source->configuration['archive_urls'] ?? []);
            return max(0, $pages - ($progress['page'] ?? 0)) + max(0, (int) ceil(count($progress['remaining'] ?? []) / 5) - 1);
        });
        $minimumArchiveTurns = $archiveTurnsBySource->sum();
    @endphp
    <x-filament::section heading="Collection schedule">
        <p>{{ $project->is_active ? 'Active' : 'Paused' }} · Every {{ $project->refresh_minutes }} minutes · Starts {{ $project->collection_starts_at?->format('Y-m-d H:i') ?? 'when active' }}</p>
        <p>Publication window from {{ $project->starts_on->format('Y-m-d H:i') }} through {{ $project->coverage_ends_at?->format('Y-m-d H:i') ?? 'ongoing' }}.</p>
        <p>Collection deadline (UTC): {{ $project->collection_deadline?->format('Y-m-d H:i') ?? 'Open-ended' }} {{ $project->collection_deadline?->isPast() ? '· Deadline passed' : '' }}</p>
    </x-filament::section>
    <x-filament::section heading="Source coverage">
        <p>{{ $sources->filter(fn ($s) => ($s->archive_progress['status'] ?? '') === 'traversed')->count() }} of {{ $sources->count() }} sources have traversed all configured archive pages. Publishers may have additional material outside those pages.</p>
        @if ($project->collection_deadline && $minimumArchiveTurns > 0)
            <p>At least {{ $minimumArchiveTurns }} archive batches remain. New pages can require multiple batches.</p>
            @if (($archiveTurnsBySource->max() ?? 0) > 1 + max(0, ceil(now()->diffInMinutes($project->collection_deadline, false))))
                <p role="status">Deadline at risk: one source needs more archive batches than the remaining scheduler checks can plan.</p>
            @endif
        @endif
        <div style="overflow-x:auto"><table style="width:100%;text-align:left">
            <thead><tr><th>Source</th><th>Collection</th><th>Archive work outstanding</th><th>Current jobs</th></tr></thead>
            <tbody>
            @foreach ($sources as $source)
                @php
                    $pages = count($source->configuration['archive_urls'] ?? []);
                    $progress = $source->archive_progress ?? [];
                @endphp
                <tr>
                    <td>{{ $source->name }}</td>
                    <td>{{ $source->paused_by_editor ? 'Paused' : ($source->is_enabled ? 'Enabled' : 'Disabled') }} · {{ $source->health }}</td>
                    <td>
                        @if ($pages)
                            {{ $pages - ($progress['page'] ?? 0) }} of {{ $pages }} pages remaining · {{ $progress['status'] ?? 'Pending' }}
                            @if (!empty($progress['remaining'])) · {{ count($progress['remaining']) }} links on current page @endif
                            @if (($progress['status'] ?? '') === 'blocked')
                                <p>{{ $progress['error'] }}</p>
                                <x-filament::button size="sm" wire:click="retryArchive({{ $source->id }})">Retry archive</x-filament::button>
                            @endif
                        @else
                            Archive coverage unknown · no archive pages configured
                        @endif
                    </td>
                    <td>{{ $pending->get($source->id,collect())->map(fn ($run) => $run->kind.' · '.$run->status)->join(', ') ?: '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </x-filament::section>
</x-filament-panels::page>
