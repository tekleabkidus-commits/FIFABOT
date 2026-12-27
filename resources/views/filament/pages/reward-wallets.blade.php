@php $etb = fn ($cents): string => number_format($cents / 100, 2); @endphp
<x-filament-panels::page>
    <div class="kb-stats">
        <x-kb.stat label="Wallets" :value="number_format($walletCount)" />
        <x-kb.stat label="Can be taken out" :value="$etb($walletAvailable).' ETB'" />
        <x-kb.stat label="Earned so far" :value="$etb($walletEarned).' ETB'" />
        <x-kb.stat label="Frozen" :value="number_format($walletSuspended)" />
    </div>
    @if ($selected)
        <x-kb.card :title="$selected->first_name ?: 'Unnamed member'" sub="Last 25 changes" flush>
            <x-slot:actions><button type="button" class="kb-btn" wire:click="clearSelection">Close</button></x-slot:actions>
            <div class="kb-scroll"><table class="kb-table">
                <thead><tr><th>When</th><th>What</th><th class="num">Change</th><th class="num">Balance</th></tr></thead>
                <tbody>
                    @forelse ($ledger as $entry)
                        <tr><td>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->timezone($tz)->format('j M Y, H:i') }}</td><td>{{ ucfirst(str_replace('_', ' ', $entry->entry_type)) }}</td><td class="num">{{ $entry->change_cents > 0 ? '+' : '' }}{{ $etb($entry->change_cents) }}</td><td class="num">{{ $etb($entry->balance_after_cents) }}</td></tr>
                    @empty<tr><td colspan="4"><x-kb.empty icon="wallet" title="No changes yet" /></td></tr>@endforelse
                </tbody>
            </table></div>
            <form wire:submit="adjust" class="kb-inline-form is-boxed">
                <label>Add or take away (ETB)<input type="number" min="-10000" max="10000" step="1" wire:model="adjustmentEtb"></label>
                <label class="is-wide">Why?<input type="text" minlength="8" maxlength="250" wire:model="adjustmentReason" placeholder="Kept in the activity log"></label>
                <button type="submit" class="kb-btn is-primary" wire:confirm="Change this person's balance now?">Change balance</button>
                @error('adjustmentEtb')<p class="kb-error" role="alert">{{ $message }}</p>@enderror
                @error('adjustmentReason')<p class="kb-error" role="alert">{{ $message }}</p>@enderror
            </form>
        </x-kb.card>
    @endif
    <x-kb.card flush>
        <div class="kb-toolbar"><form wire:submit="search" class="kb-search"><x-kb.icon name="magnifying-glass" /><input type="search" wire:model="query" maxlength="80" placeholder="Name, @username or ID" aria-label="Search wallets"></form></div>
        <div class="kb-scroll"><table class="kb-table">
            <thead><tr><th>Person</th><th class="num">Balance</th><th class="num">Earned</th><th class="num">Taken out</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($wallets as $wallet)
                    <tr wire:key="wallet-{{ $wallet->user_id }}">
                        <td><strong>{{ $wallet->first_name ?: 'Unnamed member' }}</strong><small>{{ $wallet->username ? '@'.$wallet->username : $wallet->tg_chat_id }}</small></td>
                        <td class="num"><strong>{{ $etb($wallet->balance_cents) }}</strong></td><td class="num">{{ $etb($wallet->earned_cents) }}</td><td class="num">{{ $etb($wallet->redeemed_cents) }}</td>
                        <td><x-kb.badge :tone="$wallet->suspended_at ? 'danger' : 'success'">{{ $wallet->suspended_at ? 'Frozen' : 'Active' }}</x-kb.badge></td>
                        <td class="num"><div class="kb-row">
                            <button type="button" class="kb-btn" wire:click="selectUser({{ $wallet->user_id }})">Open</button>
                            @if ($wallet->suspended_at)<button type="button" class="kb-btn" wire:click="freeze({{ $wallet->user_id }}, false)" wire:confirm="Unfreeze this wallet?">Unfreeze</button>
                            @else<button type="button" class="kb-btn" wire:click="freeze({{ $wallet->user_id }})" wire:confirm="Freeze this wallet? The person can no longer earn or take out rewards.">Freeze</button>@endif
                        </div></td>
                    </tr>
                @empty<tr><td colspan="6"><x-kb.empty icon="wallet" title="No wallets found">A wallet appears when someone earns their first reward.</x-kb.empty></td></tr>@endforelse
            </tbody>
        </table></div>
        {{ $wallets->links('filament.partials.pagination') }}
    </x-kb.card>
</x-filament-panels::page>
