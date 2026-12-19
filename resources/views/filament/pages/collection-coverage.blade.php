<x-filament-panels::page>
    <x-filament::section heading="Collection schedule">
        <p>{{ $project->is_active ? 'Active' : 'Paused' }} · Every {{ $project->refresh_minutes }} minutes · Starts {{ $project->collection_starts_at?->copy()->timezone(config('prism.display_timezone'))->format('Y-m-d H:i T') ?? 'when active' }}</p>
        <p>Publication window from {{ $project->starts_on->copy()->timezone(config('prism.display_timezone'))->format('Y-m-d H:i T') }} through {{ $project->coverage_ends_at?->copy()->timezone(config('prism.display_timezone'))->format('Y-m-d H:i T') ?? 'ongoing' }}.</p>
        <p>Collection deadline: {{ $project->collection_deadline?->copy()->timezone(config('prism.display_timezone'))->format('Y-m-d H:i T') ?? 'Open-ended' }} {{ $project->collection_deadline?->isPast() ? '· Deadline passed' : '' }}</p>
    </x-filament::section>
    <x-filament::section heading="Daily coverage">
        <p>Archive planning has reached <strong>{{ $latest ?? 'no dates yet' }}</strong>.
            @if ($through) Every outlet has been fully checked from the project start through {{ $through }}.
            @else Full archive coverage has yet to be verified from the project start. @endif
            @if ($gap) The earliest recorded gap is {{ $gap }}. @endif
        </p>
        @if ($gaps->isNotEmpty())
            <label>Days with coverage gaps
                <select wire:change="$set('day', $event.target.value)">
                    <option value="">Choose a day</option>
                    @foreach ($gaps as $date => $outlets)
                        <option value="{{ $date }}" @selected($selected === $date)>{{ $date }} · {{ $outlets }} {{ \Illuminate\Support\Str::plural('outlet', $outlets) }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <label>Publication date (Lagos) <input type="date" value="{{ $selected }}" wire:change="$set('day', $event.target.value)"></label>
        <p style="margin-block: 1rem"><strong>{{ $entryCounts->sum() }} {{ \Illuminate\Support\Str::plural('entry', $entryCounts->sum()) }} on file</strong> with a publication date of {{ $selected }} in Lagos.
            Archive verified for <strong>{{ $rows->where('status','completed')->count() }} of {{ $sources->count() }} outlets</strong>.
        </p>
        @if (auth()->user()->can('project-collection') && $retryCount && $project->is_active && ! $project->collection_deadline?->isPast() && ! $project->collection_starts_at?->isFuture())
            <x-filament::button size="sm" wire:click="retryDay('{{ $selected }}')">Retry {{ $retryCount }} eligible {{ \Illuminate\Support\Str::plural('outlet', $retryCount) }} for {{ $selected }}</x-filament::button>
        @endif
        <div style="overflow-x:auto"><table style="width:100%;text-align:left">
            <thead><tr><th>Outlet</th><th>Archive check</th><th>Entries on file</th><th>Recorded feed checks</th></tr></thead>
            <tbody>
            @foreach ($sources as $source)
                @php
                    $row = $rows->get($source->id);
                    $checks = $live->get($source->id,collect());
                @endphp
                <tr style="vertical-align:top;border-top:1px solid #d1d5db"><td style="padding: .65rem .75rem .65rem 0; border-top: 1px solid #d1d5db">{{ $source->name }}</td><td>
                    @if ($row)
                        {{ $row->status === 'completed' ? ($row->collected + $row->unchanged ? 'Checked, matches found' : 'Checked, zero matches') : (['gap'=>'Not checked', 'partial'=>'Partially checked', 'failed'=>'Check failed', 'blocked'=>'Check blocked'][$row->status] ?? ucfirst($row->status)) }}
                        @if ($row->error)<p>{{ $row->error }}</p>@endif
                        @foreach ($row->checkpoint['listings'] ?? [] as $index => $listing)
                            <div>{{ $index < ($row->checkpoint['page'] ?? 0) ? 'Traversed' : 'Outstanding' }} · {{ $listing }}</div>
                        @endforeach
                        @if (auth()->user()->can('project-collection') && in_array($row->status,['blocked','failed','gap','cancelled'],true) && \App\Services\DailyCollection::gap($source,$selected) === null)
                            <x-filament::button size="sm" wire:click="retryTarget({{ $row->id }})">Retry outlet</x-filament::button>
                        @endif
                    @else
                        Archive coverage unknown · awaiting day pass
                    @endif
                </td><td>{{ $entryCounts->get($source->id, 0) }}</td>
                <td>@if ($checks->isEmpty()) No dated check recorded @else {{ $checks->whereIn('status',['completed','partial'])->count() }} of {{ $checks->count() }} finished · {{ $checks->sum('collected') }} new or updated @endif</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </x-filament::section>
</x-filament-panels::page>
