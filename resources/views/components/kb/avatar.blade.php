@props(['name' => null, 'size' => 'md'])
<span {{ $attributes->class(['kb-avatar', 'is-'.$size]) }} data-hue="{{ crc32((string) $name) % 6 }}" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1)) }}</span>
