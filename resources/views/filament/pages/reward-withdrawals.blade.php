<x-filament-panels::page>
    <div class="kb-stats">
        <x-kb.stat label="Codes taken out" :value="number_format($totalIssued)" />
        <x-kb.stat label="Worth" :value="number_format($totalEtb).' ETB'" />
        <x-kb.stat label="Flagged" :value="number_format($flagged)" />
    </div>
    @if ($revealedCode)
        <div class="kb-notice is-warning" role="status"><x-kb.icon name="key" /><p><strong>Withdrawal #{{ $revealedWithdrawalId }}: <code>{{ $revealedCode }}</code></strong><br>Check who is asking before you share it. This view was logged.</p><button type="button" class="kb-btn" wire:click="hideCode">Hide</button></div>
    @endif
    <x-kb.card flush>
        <div class="kb-toolbar">
            <x-kb.segmented :options="['all' => 'All', 'issued' => 'Fine', 'flagged' => 'Flagged']" :current="$filter" method="setFilter" label="Which withdrawals" />
            <form wire:submit="searchWithdrawals" class="kb-search"><x-kb.icon name="magnifying-glass" /><input type="search" wire:model="searchTerm" placeholder="Number or Telegram ID" aria-label="Search withdrawals"></form>
        </div>
        <div class="kb-scroll"><table class="kb-table">
            <thead><tr><th>No.</th><th>Person</th><th class="num">Amount</th><th>When</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($withdrawals as $w)
                    <tr wire:key="withdrawal-{{ $w->id }}">
                        <td>#{{ $w->id }}</td>
                        <td><strong>{{ $w->first_name ?: 'Unnamed member' }}</strong><small>{{ $w->tg_chat_id }}</small></td>
                        <td class="num">{{ number_format($w->amount_cents / 100) }} ETB</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($w->created_at)->timezone($tz)->format('j M Y, H:i') }}</td>
                        <td><x-kb.badge :tone="$w->status === 'flagged' ? 'warning' : 'success'">{{ $w->status === 'flagged' ? 'Flagged' : 'Fine' }}</x-kb.badge></td>
                        <td class="num"><div class="kb-row">
                            <button type="button" class="kb-btn" wire:click="reveal({{ $w->id }})">Show code</button>
                            @if ($w->status === 'issued')<button type="button" class="kb-btn" wire:click="flag({{ $w->id }})" wire:confirm="Flag this withdrawal? The code stays valid and nothing is refunded.">Flag</button>
                            @else<button type="button" class="kb-btn" wire:click="flag({{ $w->id }}, false)">Remove flag</button>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-kb.empty icon="ticket" title="Nothing here yet">Withdrawals appear as soon as someone takes out a code.</x-kb.empty></td></tr>
                @endforelse
            </tbody>
        </table></div>
        {{ $withdrawals->links('filament.partials.pagination') }}
    </x-kb.card>
</x-filament-panels::page>
