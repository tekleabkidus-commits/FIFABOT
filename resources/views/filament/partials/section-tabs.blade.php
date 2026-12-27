@php $open = collect(\App\Filament\Support\Workspace::sections())->firstWhere('active', true); @endphp
@if ($open && count($open['tabs']) > 1)
    <nav class="kb-tabs" x-data x-init="$nextTick(() => { const tab = $el.querySelector('[aria-current]'); if (tab) $el.scrollLeft = tab.offsetLeft - ($el.clientWidth - tab.offsetWidth) / 2 })" aria-label="{{ $open['label'] }}">
        @foreach ($open['tabs'] as $tab)
            <a href="{{ $tab['url'] }}" wire:navigate @if ($tab['active']) aria-current="page" @endif>{{ $tab['label'] }}</a>
        @endforeach
    </nav>
@endif
