@auth
    @php
        $sections = \App\Filament\Support\Workspace::phoneSections();
        $elsewhere = ! in_array(true, array_column($sections, 'active'), true);
    @endphp
    <nav class="kb-phone-bar" aria-label="Main">
        @foreach ($sections as $section)
            <a href="{{ $section['url'] }}" wire:navigate @if ($section['active']) aria-current="page" @endif>
                <span><x-kb.icon :name="$section['icon']" :solid="$section['active']" />@if ($section['badge'])<b>{{ $section['badge'] > 99 ? '99+' : $section['badge'] }}</b>@endif</span>{{ $section['label'] }}
            </a>
        @endforeach
        <button type="button" @if ($elsewhere) data-current @endif x-data x-on:click="$store.sidebar.open($event.currentTarget)"><span><x-kb.icon name="bars-3" /></span>More</button>
    </nav>
@endauth
