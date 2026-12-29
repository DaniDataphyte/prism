<x-filament-panels::page class="nedo-inbox-page">
    <section class="nedo-inbox-filters nedo-desk-panel" aria-label="Inbox filters">
        @foreach (['state'=>'State','lga'=>'LGA','ward'=>'Ward','phase'=>'Update phase','question'=>'Question','incidentPhase'=>'Incident phase','incidentType'=>'Incident type'] as $key=>$label)
            @php($all = ['state'=>'All states','lga'=>'All LGAs','ward'=>'All wards','phase'=>'All phases','question'=>'All questions','incidentPhase'=>'All phases','incidentType'=>'All types'][$key])
            @if (in_array($key, ['phase', 'incidentPhase']))
                <label>{{ $label }}
                    <select wire:model.live="filters.{{ $key }}">
                        <option value="">{{ $all }}</option>
                        @foreach ($options[$key] as $value=>$name)<option value="{{ $value }}">{{ $name }}</option>@endforeach
                    </select>
                </label>
            @else
                @include('filament.nedo.searchable-filter')
            @endif
        @endforeach
    </section>
    <div class="nedo-desk" wire:loading.attr="inert" wire:target="writeWithAi">
        @include('filament.nedo.inbox-feed',['rows'=>$updates,'title'=>'Updates','kind'=>'update'])
        <section class="nedo-desk-panel nedo-desk-composer" aria-labelledby="nedo-composer-heading">
            <header class="nedo-desk-heading"><h2 id="nedo-composer-heading">Post composer</h2></header>
            <form wire:submit="saveDraft" class="nedo-desk-form">
                <div><strong>Selected evidence ({{ count($evidence) }})</strong>
                    @if (!$evidence)
                        <p>Select an answered question or an incident.</p>
                    @else
                        <div class="nedo-evidence-chips">@foreach ($evidence as $key => $item)
                            <label><input type="checkbox" wire:model.live="selected" value="{{ $key }}"> {{ $item['title'] }} · {{ $item['response'] ?: ($item['description'] ?? 'Attachment') }} · {{ $item['location'] }}</label>
                            @include('filament.nedo.used-evidence')
                        @endforeach</div>
                    @endif
                </div>
                <section class="nedo-post-copy" aria-labelledby="nedo-post-copy-title">
                    <header>
                        <h3 id="nedo-post-copy-title">Post copy</h3>
                        <button type="button" wire:click="writeWithAi" wire:loading.attr="disabled" @disabled(!$aiReady || !$evidence)
                            title="{{ !$aiReady ? 'Ask a super admin to configure the platform AI connection' : (count($evidence) > 1 ? 'Rewrite headline, card summary and caption' : 'Rewrite headline and caption') }}">Write with AI</button>
                    </header>
                    <label>Headline<input wire:model="copy.headline" maxlength="180" required></label>
                    @if (count($evidence) > 1)
                        <label>Card summary<textarea wire:model="copy.card_summary" maxlength="2000" rows="3"></textarea></label>
                    @endif
                    <label for="nedo-caption">{{ count($evidence) === 1 && $copy['format'] === 'card' ? 'Card text and social caption' : 'Supporting caption' }}</label>
                    <textarea x-on:caption-rewritten.window="$nextTick(() => { $el.scrollTop = 0 })" id="nedo-caption" wire:model="copy.caption" rows="6" maxlength="12000" required></textarea>
                    <p role="status" wire:loading wire:target="writeWithAi">Writing draft…</p>
                    @if ($beforeRewrite !== null)<button type="button" wire:click="undoRewrite">Undo rewrite</button>@endif
                    @if ($pendingTemplate !== null)<details><summary>Review updated draft</summary><strong>{{ $pendingTemplate['headline'] }}</strong>@if (filled($pendingTemplate['card_summary'] ?? null))<p><b>Card summary</b> {{ $pendingTemplate['card_summary'] }}</p>@endif<p>{{ $pendingTemplate['caption'] }}</p><button type="button" wire:click="applyTemplate">Use this draft</button></details>@endif
                </section>
                @if ($image = $photos[$copy['photo_id'] ?? ''] ?? null)
                    <div class="nedo-selected-photo"><img src="{{ $image['url'] }}" alt="Selected card image" width="75" height="75" referrerpolicy="no-referrer"><button type="button" wire:click="removeCardPhoto">Remove image</button></div>
                @endif
                <details class="nedo-post-details"><summary>Post details</summary><div>
                <label>Category<select wire:model="copy.category"><option value="">Use first selected submission</option>@foreach (\App\Models\NedoPost::CATEGORIES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                <label>Format<select wire:model.live="copy.format"><option value="text">Text only</option><option value="card">Card + caption</option></select></label>
                <label>Public location<input wire:model="copy.location" maxlength="120"></label>
                <label>Observation time<input wire:model="copy.time_label" maxlength="80" placeholder="e.g. 09:00 WAT"></label>
                @if ($copy['format'] === 'card')
                    <fieldset><legend>Card image</legend>
                        @forelse ($photos as $id => $photo)
                            <label><input type="radio" name="card-image" wire:click="useCardPhoto('{{ $photo['key'] }}', '{{ $id }}')" @checked(($copy['photo_id'] ?? '') === $id)> {{ $photo['label'] }}</label>
                        @empty
                            <p>Open an image from a submission and choose Add image to post.</p>
                        @endforelse
                    </fieldset>
                @endif
                </div></details>
                @if ($copy['format'] === 'card')
                    <label>Card alt text<textarea x-bind:value="$wire.copy.alt_text || $wire.copy.headline" x-on:input="$wire.copy.alt_text = $event.target.value" maxlength="1000" rows="2"></textarea></label>
                @endif
                @if ($errors->any())<div role="alert">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveDraft">Save draft and preview</x-filament::button>
            </form>
        </section>
        @include('filament.nedo.inbox-feed',['rows'=>$incidents,'title'=>'Incidents','kind'=>'incident'])
    </div>
    @if ($previewPost)
        <dialog wire:ignore.self wire:key="review-{{ $previewPost->id }}-{{ $previewRevision }}" class="nedo-review-dialog" x-data x-init="$el.showModal()" aria-labelledby="nedo-review-title">
            <h2 id="nedo-review-title">Preview post</h2>
            @if ($previewPost->format === 'card')
                <img src="data:image/png;base64,{{ $previewPost->card_png }}" alt="{{ $previewPost->alt_text }}" width="1300" height="1300">
            @else
                <strong>{{ $previewPost->headline }}</strong>
            @endif
            <p class="whitespace-pre-wrap">{{ $previewPost->caption }}</p>
            <details><summary>Publication details</summary>
                <dl>
                    @foreach (['Headline'=>$previewPost->headline, 'Category'=>$previewPost::CATEGORIES[$previewPost->category], 'Public location'=>$previewPost->location, 'Observation time'=>$previewPost->time_label, 'Card alt text'=>$previewPost->alt_text] as $label=>$value)
                        @if (filled($value))<dt>{{ $label }}</dt><dd>{{ $value }}</dd>@endif
                    @endforeach
                </dl>
            </details>
            @if (auth()->user()->allowsProject(\Filament\Facades\Filament::getTenant(), 'publish'))
                <fieldset><legend>Send to Buffer channels</legend>
                    @foreach ($channelOptions as $id=>$name)
                        <label><input type="checkbox" wire:model="channels" value="{{ $id }}"> {{ $name }}</label>
                    @endforeach
                    <p>With no channel selected, approval publishes to the PRISM API only.</p>
                </fieldset>
            @endif
            @if ($errors->any())<div role="alert">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
            <footer>
                <x-filament::button type="button" color="gray" x-on:click="$el.closest('dialog').close()">Back to composer</x-filament::button>
                <x-filament::button color="gray" wire:click="finishDraft" wire:loading.attr="disabled">Save as draft</x-filament::button>
                @if (auth()->user()->allowsProject(\Filament\Facades\Filament::getTenant(), 'publish'))
                    <x-filament::button wire:click="publishPreview" wire:loading.attr="disabled">Approve and publish</x-filament::button>
                @endif
            </footer>
        </dialog>
    @endif
</x-filament-panels::page>
