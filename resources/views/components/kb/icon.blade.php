@props(['name', 'solid' => false])
<x-filament::icon :icon="'heroicon-'.($solid ? 's' : 'o').'-'.$name" {{ $attributes->class('kb-icon') }} />
