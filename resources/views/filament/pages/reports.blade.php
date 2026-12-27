<x-filament-panels::page>
    <div class="kb-stats">
        <x-kb.stat label="Messages delivered" :value="number_format($sentTotal)" hint="by campaigns from this period" />
        <x-kb.stat label="Tapped a button" :value="$ctr === null ? '—' : $ctr.'%'" :hint="number_format($clickTotal).' people'" />
        <x-kb.stat label="Active people" :value="number_format($activeUsers)" :hint="'of '.number_format($totalUsers)" />
        <x-kb.stat label="New people" :value="number_format(array_sum($joins))" />
    </div>
    @include('filament.partials.period-switch')
    <div class="kb-cols">
        <x-kb.daily :series="$joins" title="New people" unit="people" color="blue" />
        <x-kb.daily :series="$deliveries" title="Messages delivered" unit="messages" />
    </div>
    <x-kb.card title="Campaign results" flush>
        <div class="kb-scroll"><table class="kb-table">
            <thead><tr><th>Campaign</th><th>Status</th><th class="num">Delivered</th><th class="num">Tapped</th><th class="num">Tap rate</th><th class="num">Converted</th></tr></thead>
            <tbody>
                @forelse ($campaigns as $campaign)
                    @php $tapped = (int) ($clicks[$campaign->id]->people ?? 0); @endphp
                    <tr>
                        <td><strong>{{ $campaign->displayName() }}</strong></td>
                        <td><x-kb.badge :tone="$campaign->status->tone()">{{ $campaign->status->label() }}</x-kb.badge></td>
                        <td class="num">{{ number_format($campaign->sent) }}</td>
                        <td class="num">{{ number_format($tapped) }}</td>
                        <td class="num">{{ $campaign->sent ? round($tapped / $campaign->sent * 100, 1).'%' : '—' }}</td>
                        <td class="num">{{ number_format($conversions[$campaign->id]->people ?? 0) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-kb.empty icon="chart-bar" title="No campaigns in this period">Try a longer one.</x-kb.empty></td></tr>
                @endforelse
            </tbody>
        </table></div>
    </x-kb.card>
    @if ($sources !== [])
        <x-kb.card title="Where people come from" sub="All time, from tracking links">
            <div class="kb-meters">
                @foreach ($sources as $source => $count)
                    <div><span>{{ $source }}</span><i><b style="width: {{ max(1, round($count / max($sources) * 100)) }}%"></b></i><strong>{{ number_format($count) }}</strong></div>
                @endforeach
            </div>
        </x-kb.card>
    @endif
    @if ($experiments->isNotEmpty())
        <x-kb.card title="A/B tests" sub="Holdout is the group that got no message" flush>
            <div class="kb-scroll"><table class="kb-table">
                <thead><tr><th>Campaign</th><th>Group</th><th class="num">People</th><th class="num">Tapped</th><th class="num">Converted</th><th class="num">Rate</th></tr></thead>
                <tbody>
                    @foreach ($experiments as $experiment)
                        <tr><td>{{ $campaigns->firstWhere('id', $experiment->broadcast_id)?->displayName() }}</td><td>{{ $experiment->cohort === 'holdout' ? 'Holdout' : 'Message '.strtoupper($experiment->cohort) }}</td><td class="num">{{ number_format($experiment->audience) }}</td><td class="num">{{ number_format($experiment->clickers) }}</td><td class="num">{{ number_format($experiment->converted) }}</td><td class="num">{{ $experiment->audience ? number_format(100 * $experiment->converted / $experiment->audience, 1) : '0.0' }}%</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        </x-kb.card>
    @endif
</x-filament-panels::page>
