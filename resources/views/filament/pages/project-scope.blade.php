<x-filament-panels::page>
    <x-filament::section heading="About this project">
        @include('filament.partials.project-scope', ['project' => \Filament\Facades\Filament::getTenant()])
    </x-filament::section>
</x-filament-panels::page>
