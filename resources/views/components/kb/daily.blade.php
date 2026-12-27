{{-- One measure per day. $series: date (Y-m-d) => count. --}}
@props(['series', 'title', 'unit', 'color' => 'green'])
@php
    $max = max(1, ...array_values($series) ?: [0]);
    $total = array_sum($series);
    $first = \Illuminate\Support\Carbon::parse(array_key_first($series));
    $last = \Illuminate\Support\Carbon::parse(array_key_last($series));
@endphp
<x-kb.card {{ $attributes->class('kb-daily') }} x-data="{ day: null }">
    <header>
        <div>
            <h2>{{ $title }}</h2>
            <strong x-text="day ? day.count : @js(number_format($total))">{{ number_format($total) }}</strong>
            <small x-text="day ? day.date : @js('in '.count($series).' days')">in {{ count($series) }} days</small>
        </div>
    </header>
    <div class="kb-bars is-{{ $color }}" x-on:mouseleave="day = null" aria-hidden="true">
        <span class="kb-bars-max">{{ number_format($max) }}</span>
        @foreach ($series as $date => $count)
            <div x-on:mouseenter="day = { count: @js(number_format($count)), date: @js(\Illuminate\Support\Carbon::parse($date)->format('D j M')) }">
                <i style="height: {{ $count === 0 ? 0 : max(2, round($count / $max * 100, 1)) }}%"></i>
            </div>
        @endforeach
    </div>
    <div class="kb-bars-axis" aria-hidden="true"><span>{{ $first->format('j M') }}</span><span>{{ $last->format('j M') }}</span></div>
    <details class="kb-table-toggle">
        <summary>Show as table</summary>
        <table class="kb-table"><thead><tr><th>Day</th><th class="num">{{ ucfirst($unit) }}</th></tr></thead><tbody>
            @foreach (array_reverse($series, true) as $date => $count)<tr><td>{{ \Illuminate\Support\Carbon::parse($date)->format('D j M') }}</td><td class="num">{{ number_format($count) }}</td></tr>@endforeach
        </tbody></table>
    </details>
</x-kb.card>
