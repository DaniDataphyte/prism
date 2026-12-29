@if ($links)
    <div style="display:flex;flex-wrap:wrap;gap:.5rem">
        @foreach ($links as $url)
            @php($extension = strtolower(pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION)))
            @if (in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif']))
                @php($canAddImage = ($selectAnswers ?? false) && !isset($used[$attachmentKey]))
                <div x-data>
                    <div class="nedo-photo-thumb">
                        <img src="{{ $url }}" loading="lazy" referrerpolicy="no-referrer" alt="Attachment {{ $loop->iteration }}" width="75" height="75">
                        <div class="nedo-photo-actions">
                            <button type="button" title="Preview image" aria-label="Preview image {{ $loop->iteration }}" x-on:click="$refs.preview.showModal()">
                                <x-heroicon-o-eye aria-hidden="true" />
                            </button>
                            @if ($canAddImage)
                                <button type="button" title="Add image to post" aria-label="Add image {{ $loop->iteration }} to post" wire:click="useCardPhoto('{{ $attachmentKey }}', '{{ \App\Services\NedoCardPhotos::id($attachmentKey, $url) }}')">
                                    <x-heroicon-o-plus aria-hidden="true" />
                                </button>
                            @endif
                        </div>
                    </div>
                    <dialog x-ref="preview" aria-label="Evidence image preview" style="margin:auto;padding:1rem;border-radius:.5rem;max-width:94vw">
                        <img src="{{ $url }}" loading="lazy" referrerpolicy="no-referrer" alt="Evidence image {{ $loop->iteration }}" style="max-width:85vw;max-height:70vh;object-fit:contain">
                        <div style="display:flex;justify-content:space-between;gap:2rem;margin-top:1rem">
                            <button type="button" x-on:click="$refs.preview.close()">Close</button>
                            @if ($canAddImage)
                                <button type="button" x-on:click="$refs.preview.close()" wire:click="useCardPhoto('{{ $attachmentKey }}', '{{ \App\Services\NedoCardPhotos::id($attachmentKey, $url) }}')">Add image to post</button>
                            @endif
                        </div>
                    </dialog>
                </div>
            @else
                <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="Open attachment {{ $loop->iteration }}">
                @if (in_array($extension, ['mp4', 'webm', 'mov']))
                    <video src="{{ $url }}" muted playsinline preload="metadata" width="75" height="75" style="width:75px;height:75px;object-fit:cover;border-radius:4px"></video>
                @else
                    View attachment {{ $loop->iteration }}
                @endif
                </a>
            @endif
        @endforeach
    </div>
@endif
