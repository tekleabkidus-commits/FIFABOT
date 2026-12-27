<x-filament-panels::page>
    <div class="kb-with-preview">
        <div class="kb-stack">
            <x-kb.card title="Main buttons" sub="Always first in the bot" flush>
                <x-slot:actions>{{ $this->mainButtonsAction }}</x-slot:actions>
                @foreach (\App\Services\Bot\MainMenu::BUTTONS as $key => $default)
                    <div class="kb-line"><strong>{{ $menu->label($key) }}</strong><x-kb.badge :tone="$menu->isOn($key) ? 'success' : 'gray'">{{ $menu->isOn($key) ? 'Shown' : 'Hidden' }}</x-kb.badge></div>
                @endforeach
            </x-kb.card>
            <div>
                <h2 class="kb-h2">Extra buttons @unless ($extraOn)<x-kb.badge>Hidden in the bot</x-kb.badge>@endunless</h2>
                {{ $this->content }}
            </div>
        </div>
        <aside class="kb-preview"><h2 class="kb-h2">In Telegram</h2><x-kb.telegram :text="$welcome" :buttons="$keyboard" /></aside>
    </div>
</x-filament-panels::page>
