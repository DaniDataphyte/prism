@php
    $payload = $record->payload;
    $details = $payload['incidence_details'] ?? [];
@endphp
<div class="space-y-4">
    <div>{{ $record::CATEGORIES[$record->category] }} · {{ $record->location }} · NEDO #{{ $record->remote_id }}</div>
    @if ($record->submitted_at)
        <p>Submitted {{ $record->submitted_at->timezone(config('prism.display_timezone'))->format('j M Y, H:i T') }}</p>
    @endif
    @if ($record->category === 'incident')
        <dl class="space-y-3">
            @foreach (['time'=>'Reported incident time','description'=>'Description'] as $key=>$label)
                @if (filled($details[$key] ?? null))
                    <div><dt class="font-semibold">{{ $label }}</dt><dd class="whitespace-pre-wrap">{{ $record::displayValue($details[$key]) }}</dd></div>
                @endif
            @endforeach
        </dl>
        @include('filament.nedo.attachments', ['attachmentKey' => \App\Services\NedoEvidence::key($record), 'links' => $record::mediaLinks($details['media_files'] ?? [])])
    @else
        @foreach ($record->answeredQuestions() as $index => $question)
            @php($key = \App\Services\NedoEvidence::key($record, $index))
            @continue(isset($onlyKeys) && !in_array($key, $onlyKeys, true))
            <div class="space-y-1 nedo-answer">
                <h3 class="font-semibold">
                    @if ($selectAnswers ?? false)
                        <input id="nedo-answer-{{ $key }}" aria-label="Select {{ $question['title'] }} from submission {{ $record->remote_id }}" type="checkbox" wire:model.live="selected" value="{{ $key }}" @disabled(isset($used[$key]))>
                        <label for="nedo-answer-{{ $key }}">{{ is_numeric($index) ? (int) $index + 1 : $loop->iteration }}. {{ $question['title'] }}</label>
                    @else
                        {{ is_numeric($index) ? (int) $index + 1 : $loop->iteration }}. {{ $question['title'] }}
                    @endif
                </h3>
                @if ($selectAnswers ?? false) @include('filament.nedo.used-evidence') @endif
                @if ($question['title'] !== $question['wording'])<p>{{ $question['wording'] }}</p>@endif
                <p>Response: {{ $question['response'] !== '' ? $question['response'] : 'No response provided' }}</p>
                @if ($question['description'] !== '')<p class="whitespace-pre-wrap">{{ $question['description'] }}</p>@endif
                @include('filament.nedo.attachments', ['attachmentKey' => $key, 'links' => $question['attachments']])
            </div>
        @endforeach
    @endif
</div>
