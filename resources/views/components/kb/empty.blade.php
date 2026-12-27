@props(['icon' => 'inbox', 'title'])
<div {{ $attributes->class('kb-empty') }}>
    <x-kb.icon :name="$icon" />
    <strong>{{ $title }}</strong>
    @if (! $slot->isEmpty())<p>{{ $slot }}</p>@endif
</div>
