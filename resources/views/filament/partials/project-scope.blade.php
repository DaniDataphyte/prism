<div class="space-y-5">
    <p>{{ $project->description }}</p>
    <p><strong>Article publication dates:</strong> {{ $project->starts_on->format('j F Y, H:i \U\T\C') }} through {{ $project->coverage_ends_at?->format('j F Y, H:i \U\T\C') ?? 'ongoing' }}.</p>
    <p><strong>Scraping schedule:</strong> Every {{ $project->refresh_minutes }} minutes, starting {{ $project->collection_starts_at?->format('j F Y, H:i \U\T\C') ?? 'when active' }}. Collection deadline: {{ $project->collection_deadline?->format('j F Y, H:i \U\T\C') ?? 'open-ended' }}.</p>
    <div><strong>Issue topics</strong><ul class="list-disc pl-5 space-y-2">@foreach($project->topics as $topic)<li>{{ $topic }}</li>@endforeach</ul></div>
    <p class="text-sm text-gray-500">Current feeds support ongoing discovery. Historical archive coverage has not yet been established.</p>
</div>
