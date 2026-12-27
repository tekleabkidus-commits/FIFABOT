<div @class(['kb-reach', 'is-empty' => $count === 0])>
    <strong>{{ number_format($count) }}</strong>
    <div><span>{{ $count === 1 ? 'person' : 'people' }} will get this</span><small>{{ $count === 0 ? 'Nobody matches. Loosen the filters.' : $summary }}</small></div>
</div>
