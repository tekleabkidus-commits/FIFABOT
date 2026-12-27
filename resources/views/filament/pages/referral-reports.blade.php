@php $etb = fn (int $cents): string => number_format($cents / 100).' ETB'; @endphp
<x-filament-panels::page>
    @unless ($enabled)
        <div class="kb-notice"><x-kb.icon name="gift" /><p><strong>Rewards are off.</strong> Switch them on in <a class="kb-link" href="{{ \App\Filament\Pages\RewardSettings::getUrl() }}" wire:navigate>Setup</a> when your promo codes are ready.</p></div>
    @endunless
    <div class="kb-stats">
        <x-kb.stat label="Friends paid for" :value="number_format(array_sum($series))" :hint="'in '.count($series).' days'" />
        <x-kb.stat label="Earned" :value="$etb($periodEarned)" :hint="'in '.count($series).' days'" />
        <x-kb.stat label="Still in wallets" :value="$etb($walletBalance)" :href="\App\Filament\Pages\RewardWallets::getUrl()" />
        <x-kb.stat label="Taken out" :value="$etb($redeemed)" :hint="number_format($issued).' codes · '.number_format($availableCodes).' left'" :href="\App\Filament\Pages\RewardWithdrawals::getUrl()" />
    </div>
    @include('filament.partials.period-switch')
    <div class="kb-cols">
        <x-kb.daily :series="$series" title="Friends paid for" unit="friends" />
        <x-kb.card title="Best inviters" flush>
            @forelse ($leaders as $leader)
                <div class="kb-line">
                    <div><a href="{{ \App\Filament\Resources\Users\UserResource::getUrl('view', ['record' => $leader->referrer_user_id]) }}" wire:navigate><strong>{{ $leader->first_name ?: 'Unnamed member' }}</strong></a><small>{{ number_format($leader->qualified) }} {{ $leader->qualified === 1 ? 'friend' : 'friends' }}</small></div>
                    <strong>{{ $etb((int) $leader->earned_cents) }}</strong>
                </div>
            @empty
                <x-kb.empty icon="user-plus" title="No paid friends in this period" />
            @endforelse
        </x-kb.card>
    </div>
</x-filament-panels::page>
