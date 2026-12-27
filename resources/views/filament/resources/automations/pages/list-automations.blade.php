<x-filament-panels::page>
    @forelse ($automations as $automation)
        @php $canManage = auth()->user()->can('update', $automation); @endphp
        <x-kb.card wire:key="automation-{{ $automation->id }}" class="kb-journey">
            <header class="kb-card-head">
                <div>
                    <h2>{{ $automation->name }} <x-kb.badge :tone="$automation->is_active ? 'success' : 'gray'">{{ $automation->is_active ? 'Running' : 'Paused' }}</x-kb.badge></h2>
                    <p>{{ number_format($automation->user_states_count) }} {{ $automation->user_states_count === 1 ? 'person' : 'people' }} so far</p>
                </div>
                @if ($canManage)
                    <div class="kb-row">
                        <button type="button" class="kb-btn" wire:click="toggleAutomation({{ $automation->id }})" wire:loading.attr="disabled" @if ($automation->is_active) wire:confirm="Pause this automation? Everyone keeps their place and continues when you start it again." @endif>
                            <x-kb.icon :name="$automation->is_active ? 'pause' : 'play'" />{{ $automation->is_active ? 'Pause' : 'Start' }}
                        </button>
                        <a class="kb-btn" href="{{ \App\Filament\Resources\Automations\AutomationResource::getUrl('edit', ['record' => $automation]) }}" wire:navigate><x-kb.icon name="pencil-square" />Edit</a>
                    </div>
                @endif
            </header>
            <ol class="kb-flow">
                <li class="is-trigger"><small>When</small><strong>{{ $automation->trigger === \App\Enums\AutomationTrigger::UserJoined ? 'Someone joins the bot' : 'Someone is quiet for '.($automation->trigger_config['inactive_days'] ?? '?').' days' }}</strong></li>
                @foreach ($automation->steps as $step)
                    <li>
                        <small>After {{ $step->delay_hours >= 48 && $step->delay_hours % 24 === 0 ? ($step->delay_hours / 24).' days' : $step->delay_hours.' '.($step->delay_hours === 1 ? 'hour' : 'hours') }}</small>
                        <p>{{ \Illuminate\Support\Str::limit($step->translations->firstWhere('lang', \App\Enums\BotLanguage::En)?->text ?: 'Image only', 110) }}</p>
                        <small>{{ number_format($step->sent_count) }} sent</small>
                    </li>
                @endforeach
            </ol>
        </x-kb.card>
    @empty
        <x-kb.card><x-kb.empty icon="arrow-path-rounded-square" title="No automations yet">Greet new members, or win back people who went quiet, without lifting a finger.</x-kb.empty></x-kb.card>
    @endforelse
</x-filament-panels::page>
