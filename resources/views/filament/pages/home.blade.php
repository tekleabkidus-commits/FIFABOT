<x-filament-panels::page>
    @if ($tasks !== [])
        <x-kb.card title="Needs you" flush>
            <ul class="kb-tasks">
                @foreach ($tasks as $task)
                    <li>
                        <span class="kb-chip is-{{ $task['tone'] }}"><x-kb.icon :name="$task['icon']" /></span>
                        <div><strong>{{ $task['title'] }}</strong><small>{{ $task['detail'] }}</small></div>
                        <a class="kb-btn" href="{{ $task['url'] }}" wire:navigate>{{ $task['action'] }}</a>
                    </li>
                @endforeach
            </ul>
        </x-kb.card>
    @else
        <div class="kb-allclear"><x-kb.icon name="check-circle" solid /><strong>All caught up.</strong> Nothing needs you right now.</div>
    @endif

    <div class="kb-stats">
        <x-kb.stat label="People" :value="number_format($kpis['total'])" :hint="'+'.number_format($kpis['new_today']).' today'" :href="$urls['people']" />
        <x-kb.stat label="Active this week" :value="number_format($kpis['active_7d'])" :hint="$kpis['total'] ? round($kpis['active_7d'] / $kpis['total'] * 100).'% of everyone' : null" :href="$urls['people']" />
        <x-kb.stat label="Blocked the bot" :value="number_format($kpis['blocked'])" :hint="$kpis['total'] ? round($kpis['blocked'] / $kpis['total'] * 100, 1).'% of everyone' : null" />
        <x-kb.stat label="Chats answered" :value="$replyRate === null ? '—' : $replyRate.'%'" hint="last 30 days" :href="$urls['inbox']" />
    </div>

    @include('filament.partials.period-switch')
    <div class="kb-cols">
        <x-kb.daily :series="$joins" title="New people" unit="people" color="blue" />
        <x-kb.daily :series="$deliveries" title="Messages delivered" unit="messages" />
    </div>

    <x-kb.card title="Campaigns" flush>
        <x-slot:actions><a class="kb-link" href="{{ $urls['campaigns'] }}" wire:navigate>See all</a></x-slot:actions>
        @forelse ($campaigns as $campaign)
            <div class="kb-line">
                <div><strong>{{ $campaign->displayName() }}</strong>
                    <small>
                        @if ($campaign->scheduled_at && $campaign->status === \App\Enums\BroadcastStatus::Scheduled)
                            Goes out {{ $campaign->scheduled_at->timezone($tz)->format('D j M, H:i') }}
                        @elseif ($campaign->sent)
                            {{ number_format($campaign->sent) }} delivered · {{ $campaign->started_at?->timezone($tz)->format('j M') }}
                        @else
                            Created {{ $campaign->created_at->diffForHumans() }}
                        @endif
                    </small>
                </div>
                <x-kb.badge :tone="$campaign->status->tone()">{{ $campaign->status->label() }}</x-kb.badge>
            </div>
        @empty
            <x-kb.empty icon="megaphone" title="No campaigns yet">Use “New campaign” to send your first message.</x-kb.empty>
        @endforelse
    </x-kb.card>
</x-filament-panels::page>
