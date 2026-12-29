<section class="nedo-desk-panel" aria-labelledby="nedo-{{ $kind }}-heading">
    <header class="nedo-desk-heading">
        <h2 id="nedo-{{ $kind }}-heading">{{ $title }}</h2><span>{{ number_format($rows->total()) }}</span>
    </header>
    <div class="nedo-desk-tools">
        <input type="search" wire:model.live.debounce.300ms="{{ $kind }}Search" placeholder="Search {{ strtolower($title) }}" aria-label="Search {{ strtolower($title) }}">
    </div>
    <div class="nedo-desk-list">
        @forelse ($rows as $item)
            @php
                $row = $kind === 'update' ? $item['row'] : $item;
                $ward = $row->placeName('registration_area');
                $unit = $row->category === 'pre' ? null : $row->placeName('polling_unit');
            @endphp
            <article wire:key="nedo-source-{{ $row->id }}">
                <div class="nedo-desk-record">
                    @if ($kind === 'incident')
                        @php($key = \App\Services\NedoEvidence::key($row))
                        <input aria-label="Select submission {{ $row->remote_id }}" type="checkbox" wire:model.live="selected" value="{{ $key }}" @disabled(isset($used[$key]))>
                    @endif
                    <span>

                        @if ($kind === 'incident')
                            @include('filament.nedo.used-evidence')
                            <strong>{{ data_get($row->payload, 'incidence_details.type_label') ?: (data_get($row->payload, 'incidence_details.category') ?: 'Incident type unreported') }}</strong>
                            @php($phase = data_get($row->payload, 'phase'))
                            <small>{{ filled($phase) ? ($row::CATEGORIES[$phase] ?? $phase) : 'Phase unreported' }}</small>
                        @endif
                        <small @class(['nedo-place-heading' => $kind === 'update'])>
                            @if (filled($unit))
                                <x-heroicon-o-map-pin class="nedo-place-icon" aria-hidden="true" /> Polling unit · {{ $unit }}
                            @elseif (filled($ward) || $row->category === 'pre')
                                <x-heroicon-o-map class="nedo-place-icon" aria-hidden="true" /> {{ filled($ward) ? 'Ward · '.$ward : 'Ward name unavailable' }}
                            @else
                                Location unavailable
                            @endif
                        </small>
                        @if ($kind === 'update')
                            <small>{{ count($item['answers']) }} of {{ $item['total'] }} questions answered · {{ $row::CATEGORIES[$row->category] }}</small>
                        @endif
                        @if (filled($unit) && filled($ward))
                            <small><x-heroicon-o-map class="nedo-place-icon" aria-hidden="true" /> Ward · {{ $ward }}</small>
                        @endif
                        <small>{{ $row->placeName('lga') ?: 'LGA unreported' }} · {{ $row->placeName('state') ?: 'State unreported' }}@if ($kind === 'incident' && filled($time = data_get($row->payload, 'incidence_details.time'))) – {{ $time }}@endif</small>
                    </span>
                </div>
                <details wire:ignore.self><summary>Read submission</summary>
                    @foreach ($kind === 'update' ? $item['reports'] : [$row] as $report)
                        @include('filament.partials.nedo-submission',['record'=>$report, 'selectAnswers'=>true])
                    @endforeach
                </details>
            </article>
        @empty
            <p class="nedo-desk-empty">No {{ strtolower($title) }} match this view.</p>
        @endforelse
    </div>
    @if ($rows->hasPages())
        <footer class="nedo-desk-paging">
            <button type="button" wire:click="previousPage('{{ $rows->getPageName() }}')" @disabled($rows->onFirstPage()) aria-label="Previous {{ strtolower($title) }}">Previous</button>
            <span>{{ $rows->currentPage() }} / {{ $rows->lastPage() }}</span>
            <button type="button" wire:click="nextPage('{{ $rows->getPageName() }}')" @disabled(!$rows->hasMorePages()) aria-label="Next {{ strtolower($title) }}">Next</button>
        </footer>
    @endif
</section>
