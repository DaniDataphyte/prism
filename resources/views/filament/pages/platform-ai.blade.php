<x-filament-panels::page>
    <x-filament::section heading="Shared AI connection" description="Saving applies this provider and model to every project. Each project supplies its own editorial context.">
        <form wire:submit="save" class="space-y-6">
            {{ $this->form }}
            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit" wire:loading.attr="disabled">Save platform settings</x-filament::button>
                @if (($data['provider'] ?? 'off') !== 'off')
                    <x-filament::button type="button" color="gray" wire:click="testConnection" wire:loading.attr="disabled">Test connection</x-filament::button>
                @endif
            </div>
        </form>
    </x-filament::section>
</x-filament-panels::page>
