@props(['title' => null, 'sub' => null, 'flush' => false])
<section {{ $attributes->class(['kb-card', 'is-flush' => $flush]) }}>
    @if ($title || isset($actions))
        <header class="kb-card-head">
            <div>
                <h2>{{ $title }}</h2>
                @if ($sub)<p>{{ $sub }}</p>@endif
            </div>
            @isset($actions)<div class="kb-row">{{ $actions }}</div>@endisset
        </header>
    @endif
    {{ $slot }}
</section>
