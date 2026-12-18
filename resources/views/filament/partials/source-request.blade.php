<div class="space-y-4 text-sm">
    <p><strong>Status:</strong> {{ ucfirst($request->status) }}</p>
    @if($request->proposed_url)<p class="break-all"><strong>Suggested website:</strong> {{ $request->proposed_url }}</p>@endif
    @if($request->feed_url)<p class="break-all"><strong>Suggested feed:</strong> {{ $request->feed_url }}</p>@endif
    <p class="whitespace-pre-wrap">{{ $request->notes }}</p>
    @if($request->resolution)<div><strong>Developer response</strong><p class="whitespace-pre-wrap">{{ $request->resolution }}</p></div>@else<p class="text-gray-500">Waiting for developer review. This request does not activate or change collection.</p>@endif
</div>
