<div class="nedo-filter-picker" wire:key="nedo-picker-{{ $key }}"
    x-data="{
        open: false, query: '',
        close() { this.open = false; this.query = '' },
        move(direction) {
            const choices = [...this.$refs.results.querySelectorAll('button')].filter(button => button.offsetHeight);
            const current = choices.indexOf(document.activeElement);
            const next = current < 0 ? (direction > 0 ? 0 : choices.length - 1) : current + direction;
            choices[next]?.focus();
        }
    }"
    @click.outside="close()" @focusout="if (!$el.contains($event.relatedTarget)) close()"
    @keydown.escape.stop="close(); $refs.trigger.focus()">
    <label for="nedo-filter-{{ $key }}">{{ $label }}</label>
    <button id="nedo-filter-{{ $key }}" type="button" class="nedo-filter-trigger" x-ref="trigger"
        aria-controls="nedo-menu-{{ $key }}" :aria-expanded="open"
        @click="if (open) close(); else { open = true; $nextTick(() => $refs.search.focus()) }">
        <span>{{ $options[$key][$filters[$key]] ?? $all }}</span>
        <span aria-hidden="true">▾</span>
    </button>
    <div id="nedo-menu-{{ $key }}" class="nedo-filter-menu" x-cloak x-show="open"
        @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)">
        <input x-ref="search" x-model="query" type="search" autocomplete="off"
            placeholder="Search…" aria-label="Search {{ $label }}">
        <div x-ref="results" class="nedo-filter-results">
            @foreach (['' => $all] + $options[$key] as $value => $name)
                <button type="button" data-label="{{ $name }}" value="{{ $value }}"
                    x-show="$el.dataset.label.toLowerCase().includes(query.trim().toLowerCase())"
                    aria-pressed="{{ (string) $value === $filters[$key] ? 'true' : 'false' }}"
                    @click="$wire.set('filters.{{ $key }}', $el.value); close(); $refs.trigger.focus()">{{ $name }}</button>
            @endforeach
            <p role="status" x-show="query.trim() && ![...$refs.results.querySelectorAll('button')].some(b => b.dataset.label.toLowerCase().includes(query.trim().toLowerCase()))">No matches</p>
        </div>
    </div>
</div>
