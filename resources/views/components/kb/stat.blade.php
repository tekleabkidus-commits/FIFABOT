@props(['label', 'value', 'hint' => null, 'href' => null])
@php $tag = $href ? 'a' : 'div'; @endphp
<{{ $tag }} @if($href) href="{{ $href }}" wire:navigate @endif {{ $attributes->class('kb-stat') }}>
    <span>{{ $label }}</span>
    <strong>{{ $value }}</strong>
    @if ($hint)<small>{{ $hint }}</small>@endif
</{{ $tag }}>
