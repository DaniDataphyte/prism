<x-filament-panels::page>
    <x-filament::section heading="Assessment status">
        <dl>
            <dt>Rule-based screening and assessment</dt><dd>Active</dd>
            <dt>AI assessment of entries</dt><dd>{{ $active ? 'Active' : 'Inactive' }}@if ($latest) · Last assessment {{ $latest }}@endif</dd>
            <dt>Project guidance version</dt><dd><code>{{ $version }}</code></dd>
        </dl>
    </x-filament::section>
    @foreach (['context' => 'Project context', 'instructions' => 'Assessment instructions', 'examples' => 'Worked examples'] as $key => $heading)
        <x-filament::section :heading="$heading">
            <div class="space-y-3">
                @foreach (preg_split('/\R\s*\R/u', $guidance[$key]) as $paragraph)
                    <p>{{ $paragraph }}</p>
                @endforeach
            </div>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
