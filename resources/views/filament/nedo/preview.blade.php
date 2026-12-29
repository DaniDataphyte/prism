<div class="space-y-4">
    @if ($post->card_png)
        <img style="max-width:min(100%, 42rem);height:auto" width="1300" height="1300" alt="{{ $post->alt_text }}" src="data:image/png;base64,{{ $post->card_png }}">
    @elseif ($post->headline)
        <h3 class="font-semibold">{{ $post->headline }}</h3>
    @endif
    <p class="whitespace-pre-line">{{ $post->caption }}</p>
    <dl class="space-y-2">
        @foreach (['Headline'=>$post->format === 'card' ? $post->headline : null, 'Category'=>\App\Models\NedoPost::CATEGORIES[$post->category], 'Public location'=>$post->location, 'Observation time'=>$post->time_label, 'Card alt text'=>$post->alt_text] as $label=>$value)
            @if (filled($value))
                <div><dt class="font-semibold">{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endif
        @endforeach
    </dl>
    @if (auth()->user()->can('project-review'))
        @include('filament.nedo.sources')
    @endif
    @foreach ($post->deliveries as $delivery)
        <p><strong>{{ $delivery->channel_name }}</strong> · {{ $delivery->status }} @if($delivery->remote_status) ({{ $delivery->remote_status }}) @endif {{ $delivery->detail }}</p>
    @endforeach
</div>
