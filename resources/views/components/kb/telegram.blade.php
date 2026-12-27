{{-- A message exactly as a member sees it in Telegram. --}}
@props(['text' => null, 'image' => null, 'buttons' => [], 'poll' => null, 'placeholder' => 'Your message appears here as you type.'])
<div {{ $attributes->class('kb-tg') }} role="img" aria-label="Telegram message preview">
    <div class="kb-tg-bubble">
        @if ($image)<img src="{{ $image }}" alt="">@endif
        @if ($poll)
            <b>{{ $poll['question'] ?: 'Your question' }}</b>
            <small>{{ $poll['anonymous'] ? 'Anonymous poll' : 'Public poll' }}</small>
            @foreach ($poll['options'] as $option)<span class="kb-tg-option">{{ $option }}</span>@endforeach
        @elseif (filled($text))
            <p>{{ $text }}</p>
        @elseif (! $image)
            <p class="is-placeholder">{{ $placeholder }}</p>
        @endif
        <time>{{ now()->timezone(config('app.display_timezone'))->format('H:i') }}</time>
    </div>
    @foreach ($buttons as $row)
        <div class="kb-tg-keys">@foreach ($row as $button)<span>{{ $button['text'] }}@if (isset($button['url']))<i>↗</i>@endif</span>@endforeach</div>
    @endforeach
</div>
