@props(['tone' => 'gray'])
<span {{ $attributes->class(['kb-badge', 'is-'.$tone]) }}>{{ $slot }}</span>
