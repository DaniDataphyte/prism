<section>
    <h3 class="font-semibold">Source submissions</h3>
    @foreach ($sources as $source)
        <details class="mt-2">
            <summary>{{ \App\Models\NedoPost::CATEGORIES[$source->category] }} · {{ $source->location }} · #{{ $source->remote_id }}</summary>
            @include('filament.partials.nedo-submission', ['record' => $source, 'onlyKeys' => $post->evidence_keys])
        </details>
    @endforeach
</section>
