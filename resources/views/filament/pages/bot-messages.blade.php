<x-filament-panels::page>
    <div class="kb-messages">
        <x-kb.card flush>
            <nav class="kb-picker" aria-label="Messages">
                @foreach ($groups as $group => $messages)
                    <details @if (array_key_exists($selectedKey, $messages)) open @endif wire:key="group-{{ $group }}" wire:ignore.self>
                        <summary>{{ $group }}<small>{{ count($messages) }}</small></summary>
                        @foreach ($messages as $key => $message)
                            <button type="button" wire:click="selectMessage('{{ $key }}')" @if ($selectedKey === $key) aria-current="true" @endif>{{ $message['title'] }}</button>
                        @endforeach
                    </details>
                @endforeach
            </nav>
        </x-kb.card>
        <x-kb.card :title="$selectedMessage['title']" :sub="$selectedMessage['description']">
            <form wire:submit="save" class="kb-form">
                {{ $this->form }}
                @if ($selectedMessage['tokens'])
                    <p class="kb-muted">Filled in for each person: @foreach ($selectedMessage['tokens'] as $token)<code>{{ '{'.$token.'}' }}</code> @endforeach</p>
                @endif
                <div class="kb-row">
                    <button type="submit" class="kb-btn is-primary" wire:loading.attr="disabled" wire:target="save">Save message</button>
                    <button type="button" class="kb-btn" wire:click="resetEditor">Undo changes</button>
                </div>
            </form>
        </x-kb.card>
        <aside class="kb-preview"><h2 class="kb-h2">In Telegram</h2><x-kb.telegram :text="$previewText" :image="$previewImage" /></aside>
    </div>
</x-filament-panels::page>
