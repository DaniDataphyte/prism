<div class="space-y-3">
    <strong>{{ $item->test_result['sample']['title'] ?? 'No usable article' }}</strong>
    <p>{{ $item->test_result['sample']['source_url'] ?? '' }}</p>
    <p>{{ $item->test_result['sample']['published_at'] ?? '' }}</p>
    <p class="whitespace-pre-wrap">{{ $item->test_result['sample']['body'] ?? '' }}</p>
    @foreach ($item->test_result['errors'] ?? [] as $error)
        <p>{{ is_string($error) ? $error : json_encode($error) }}</p>
    @endforeach
</div>
