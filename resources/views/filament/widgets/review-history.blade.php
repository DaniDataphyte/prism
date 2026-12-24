<x-filament-widgets::widget>
    <x-filament::section heading="Review history" description="Recent editorial decisions and source updates.">
        <div class="space-y-4">
        @forelse($events as $event)
            <div class="border-b border-gray-200 pb-3 dark:border-gray-700">
                <p><strong>{{ ucfirst(str_replace('_', ' ', $event->action)) }}</strong> · {{ $event->created_at->copy()->timezone(config('prism.display_timezone'))->format('j M Y, H:i T') }} @if($event->user_id) · {{ \App\Models\User::find($event->user_id)?->name ?? 'Former editor' }} @endif</p>
                @if($event->notes)<p class="text-sm text-gray-500">{{ $event->notes }}</p>@endif
            </div>
        @empty
            <p class="text-sm text-gray-500">No editorial decisions yet.</p>
        @endforelse
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
