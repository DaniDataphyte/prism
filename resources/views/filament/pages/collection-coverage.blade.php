<x-filament-panels::page>
    <x-filament::section heading="Collection schedule">
        <p>{{ $project->is_active ? 'Active' : 'Paused' }} · Every {{ $project->refresh_minutes }} minutes · Starts {{ $project->collection_starts_at?->copy()->timezone(config('prism.display_timezone'))->format('Y-m-d H:i T') ?? 'when active' }}</p>
        <p>Publication window from {{ $project->starts_on->copy()->timezone(config('prism.display_timezone'))->format('Y-m-d H:i T') }} through {{ $project->coverage_ends_at?->copy()->timezone(config('prism.display_timezone'))->format('Y-m-d H:i T') ?? 'ongoing' }}.</p>
        <p>Collection deadline: {{ $project->collection_deadline?->copy()->timezone(config('prism.display_timezone'))->format('Y-m-d H:i T') ?? 'Open-ended' }} {{ $project->collection_deadline?->isPast() ? '· Deadline passed' : '' }}</p>
    </x-filament::section>
    <x-filament::section heading="Daily coverage">
        <p>Latest historical target: {{ $latest ?? 'Awaiting first pass' }} · Fully checked through: {{ $through ?? 'No complete day yet' }} · Earliest recorded gap: {{ $gap ?? 'None recorded' }}</p>
        <label>Publication date (Lagos) <input type="date" value="{{ $selected }}" wire:change="$set('day', $event.target.value)"></label>
        <div style="overflow-x:auto"><table style="width:100%;text-align:left">
            <thead><tr><th>Outlet</th><th>Archive coverage for {{ $selected }}</th><th>Archive results</th><th>Feed checks for this day</th></tr></thead>
            <tbody>
            @foreach ($project->sources()->orderBy('name')->get() as $source)
                @php
                    $row = $rows->get($source->id);
                    $checks = $live->get($source->id,collect());
                @endphp
                <tr><td>{{ $source->name }}</td><td>
                    @if ($row)
                        {{ $row->status === 'completed' ? ($row->collected + $row->unchanged ? 'Checked, matches found' : 'Checked, zero matches') : ucfirst($row->status) }}
                        @if ($row->error)<p>{{ $row->error }}</p>@endif
                        @foreach ($row->checkpoint['listings'] ?? [] as $index => $listing)
                            <div>{{ $index < ($row->checkpoint['page'] ?? 0) ? 'Traversed' : 'Outstanding' }} · {{ $listing }}</div>
                        @endforeach
                        @if (in_array($row->status,['blocked','failed','gap','cancelled'],true) && \App\Services\DailyCollection::gap($source,$selected) === null)
                            <x-filament::button size="sm" wire:click="retryTarget({{ $row->id }})">Retry day</x-filament::button>
                        @endif
                    @else
                        Archive coverage unknown · awaiting day pass
                    @endif
                </td><td>{{ $row ? "$row->collected new or updated · $row->unchanged unchanged" : '—' }}</td>
                <td>{{ $checks->whereIn('status',['completed','partial'])->count() }} finished · {{ $checks->sum('collected') }} new or updated</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </x-filament::section>
</x-filament-panels::page>
