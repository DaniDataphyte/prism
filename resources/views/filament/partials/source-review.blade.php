<div class="space-y-4 text-sm">
    <dl class="space-y-2">
        <div><dt class="font-semibold">Current website</dt><dd class="break-all"><a href="{{ $source->url }}" target="_blank" rel="noopener noreferrer">{{ $source->url }}</a></dd></div>
        <div><dt class="font-semibold">Current collection feed</dt><dd class="break-all">{{ $source->configuration['feed_url'] ?? 'Not configured' }}</dd></div>
        <div><dt class="font-semibold">Collection</dt><dd>{{ $source->paused_by_editor ? 'Paused by editor' : ($source->is_enabled ? 'Enabled by developer' : 'Not enabled') }}</dd></div>
    </dl>
    @if($source->last_diagnostics)
        <details><summary class="cursor-pointer">Collection method checks</summary><pre class="mt-2 whitespace-pre-wrap break-all text-xs">{{ json_encode($source->last_diagnostics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></details>
    @endif
    @if($source->last_error)
        <p class="font-medium">{{ \App\Services\SourceHealth::label($source->last_error) }}</p>
        <details><summary class="cursor-pointer">Technical details</summary><pre class="mt-2 whitespace-pre-wrap break-all text-xs">{{ $source->last_error }}</pre></details>
    @endif
    @if($pendingWebsite = $source->pendingWebsiteCorrection())
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
            <p class="font-semibold">Website correction awaiting developer testing</p>
            <p class="mt-1 break-all">{{ $pendingWebsite->proposed_url }}</p>
            <p class="mt-1">The editable field below shows this pending correction. The current website above has not changed.</p>
        </div>
    @endif
    @if($pending = $source->pendingFeedCorrection())
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
            <p class="font-semibold">Feed correction awaiting developer testing</p>
            <p class="mt-1 break-all">{{ $pending->feed_url }}</p>
            <p class="mt-1">The editable field below shows this pending correction. The current collection feed above has not changed.</p>
        </div>
    @endif
    <p class="text-gray-500">Correct the name, website URL, feed URL, or notes below. Name and notes save immediately; URL changes are submitted for developer testing.</p>
    @if($source->events()->exists())
        <details><summary class="cursor-pointer">Recent changes</summary><ul class="mt-2 space-y-1">@foreach($source->events()->limit(5)->get() as $event)<li>{{ ucfirst(str_replace('_',' ',$event->action)) }} · {{ $event->created_at->copy()->timezone(config('prism.display_timezone'))->format('j M Y, H:i T') }}</li>@endforeach</ul></details>
    @endif
</div>
