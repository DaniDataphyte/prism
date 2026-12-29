@if (isset($used[$key]))
    <a class="underline" href="{{ route('nedo.posts') }}/{{ $used[$key] }}" target="_blank" rel="noopener">Used in published post #{{ $used[$key] }}</a>
@endif
