<x-filament-panels::page>
    <div class="kb-stats">
        @foreach ($denominations as $amount)
            @php $left = (int) ($ready[$amount * 100] ?? 0); @endphp
            <x-kb.stat :label="$amount.' ETB codes'" :value="number_format($left)" :hint="$left === 0 ? 'Out of stock. Balances stay safe.' : 'ready to give out'" />
        @endforeach
        <x-kb.stat label="Given out" :value="number_format($issuedTotal)" />
    </div>
    <x-kb.card title="Add codes" sub="Excel or CSV. First column: code. Second column: amount (optional).">
        <form wire:submit="importPromoCodes" class="kb-inline-form">
            <label>File<input type="file" wire:model="spreadsheet" accept=".xlsx,.csv"></label>
            <label>If no amount is given
                <select wire:model="denomination">@foreach (\App\Services\Rewards\RewardService::DENOMINATIONS as $amount)<option value="{{ $amount }}">{{ $amount }} ETB</option>@endforeach</select>
            </label>
            <button type="submit" class="kb-btn is-primary" wire:loading.attr="disabled" wire:target="importPromoCodes,spreadsheet">Add codes</button>
        </form>
        @error('spreadsheet')<p class="kb-error" role="alert">{{ $message }}</p>@enderror
        @error('denomination')<p class="kb-error" role="alert">{{ $message }}</p>@enderror
        @if ($lastImport)<p class="kb-muted" role="status">{{ $lastImport }}</p>@endif
    </x-kb.card>
    <x-kb.card flush>
        <div class="kb-toolbar">
            <x-kb.segmented :options="['all' => 'All', 'available' => 'Ready', 'issued' => 'Given out', 'disabled' => 'Off']" :current="$filter" method="setFilter" label="Which codes" />
            <form wire:submit="searchInventory" class="kb-search"><x-kb.icon name="magnifying-glass" /><input type="search" wire:model="searchTerm" placeholder="Code no. or Telegram ID" aria-label="Search codes"></form>
        </div>
        <div class="kb-scroll"><table class="kb-table">
            <thead><tr><th>No.</th><th>Amount</th><th>Status</th><th>Given to</th><th>Added</th><th></th></tr></thead>
            <tbody>
                @forelse ($codes as $code)
                    <tr wire:key="code-{{ $code->id }}">
                        <td>#{{ $code->id }}</td><td>{{ number_format($code->denomination_cents / 100) }} ETB</td>
                        <td><x-kb.badge :tone="['available' => 'success', 'issued' => 'info'][$code->status] ?? 'gray'">{{ ['available' => 'Ready', 'issued' => 'Given out', 'disabled' => 'Off'][$code->status] ?? ucfirst($code->status) }}</x-kb.badge></td>
                        <td>{{ $code->tg_chat_id ?? '—' }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($code->created_at)->timezone($tz)->format('j M Y') }}</td>
                        <td class="num">
                            @if ($code->status === 'available')<button type="button" class="kb-btn" wire:click="setStatus({{ $code->id }}, 'disabled')" wire:confirm="Turn this code off? It will not be given out.">Turn off</button>
                            @elseif ($code->status === 'disabled')<button type="button" class="kb-btn" wire:click="setStatus({{ $code->id }}, 'available')">Turn on</button>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-kb.empty icon="ticket" title="No codes here">Add a file above, or change the filter.</x-kb.empty></td></tr>
                @endforelse
            </tbody>
        </table></div>
        {{ $codes->links('filament.partials.pagination') }}
    </x-kb.card>
</x-filament-panels::page>
