{{-- Settings-style pages: one form, one save button that stays in reach. --}}
<x-filament-panels::page>
    <form wire:submit="save" class="kb-form">
        {{ $this->form }}
        @if ($canSave)
            <div class="kb-savebar"><button type="submit" class="kb-btn is-primary" wire:loading.attr="disabled" wire:target="save">Save changes</button></div>
        @else
            <div class="kb-notice"><x-kb.icon name="lock-closed" /><p><strong>Read-only access.</strong> Only an Owner can change these settings.</p></div>
        @endif
    </form>
</x-filament-panels::page>
