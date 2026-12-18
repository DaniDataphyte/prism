<div class="space-y-5">
    <p>{{ $project->description }}</p>
    <p><strong>Collection period:</strong> {{ $project->starts_on->format('j F Y') }} onwards.</p>
    <div><strong>Issue topics</strong><ul class="list-disc pl-5 space-y-2">@foreach($project->topics as $topic)<li>{{ $topic }}</li>@endforeach</ul></div>
    <p class="text-sm text-gray-500">Current feeds support ongoing discovery. Historical archive coverage has not yet been established.</p>
</div>
