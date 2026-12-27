@php use App\Filament\Resources\Broadcasts\BroadcastResource; @endphp
<x-filament-panels::page>
    <x-kb.card flush>
        <header class="kb-card-head">
            <h2>{{ $monthLabel }}</h2>
            <div class="kb-row" role="group" aria-label="Change month">
                <button type="button" class="kb-iconbtn" wire:click="previousMonth" aria-label="Previous month"><x-kb.icon name="chevron-left" /></button>
                <button type="button" class="kb-btn" wire:click="currentMonth">Today</button>
                <button type="button" class="kb-iconbtn" wire:click="nextMonth" aria-label="Next month"><x-kb.icon name="chevron-right" /></button>
            </div>
        </header>
        <div class="kb-calendar" role="table" aria-label="Scheduled campaigns, {{ $monthLabel }}">
            <div role="row">@foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $day)<span role="columnheader">{{ $day }}</span>@endforeach</div>
            @foreach ($weeks as $week)
                <div role="row">
                    @foreach ($week as $day)
                        <div role="cell" @class(['is-out' => ! $day['isCurrentMonth'], 'is-today' => $day['isToday']])>
                            <time datetime="{{ $day['date'] }}">{{ $day['label'] }}</time>
                            @foreach ($day['events']->take(3) as $campaign)
                                @php $label = $campaign->scheduled_at->timezone($timezone)->format('H:i').' '.$campaign->displayName(); @endphp
                                @if (BroadcastResource::canEdit($campaign))<a href="{{ BroadcastResource::getUrl('edit', ['record' => $campaign]) }}" wire:navigate title="{{ $label }}">{{ $label }}</a>@else<span title="{{ $label }}">{{ $label }}</span>@endif
                            @endforeach
                            @if ($day['events']->count() > 3)<small>+{{ $day['events']->count() - 3 }} more</small>@endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </x-kb.card>
    <x-kb.card title="Coming up" flush>
        @forelse ($monthEvents as $campaign)
            <div class="kb-line">
                <div><strong>{{ $campaign->displayName() }}</strong><small>{{ $campaign->scheduled_at->timezone($timezone)->format('D j M, H:i') }}{{ $campaign->recurrence ? ' · repeats '.($campaign->recurrence['frequency'] ?? '') : '' }}</small></div>
                @if ($campaign->approved_at)<x-kb.badge tone="success">Approved</x-kb.badge>@endif
            </div>
        @empty
            <x-kb.empty icon="calendar-days" title="Nothing scheduled this month">Pick “Schedule” when you create a campaign.</x-kb.empty>
        @endforelse
    </x-kb.card>
</x-filament-panels::page>
