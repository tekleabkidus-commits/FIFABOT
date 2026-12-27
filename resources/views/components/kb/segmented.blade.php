{{-- Buttons that call one Livewire method with the chosen value. --}}
@props(['options', 'current', 'method', 'label'])
<div {{ $attributes->class('kb-segmented') }} role="group" aria-label="{{ $label }}">
    @foreach ($options as $value => $text)
        <button type="button" wire:click="{{ $method }}(@js($value))" wire:loading.attr="disabled" aria-pressed="{{ $current === $value ? 'true' : 'false' }}">{{ $text }}</button>
    @endforeach
</div>
