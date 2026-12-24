<x-filament-panels::page>
    <x-filament::section heading="About this project">
        @if ($entryUnit)<p><strong>One entry represents</strong> {{ $entryUnit }}</p>@endif
        @include('filament.partials.project-scope', ['project' => \Filament\Facades\Filament::getTenant()])
    </x-filament::section>
</x-filament-panels::page>
