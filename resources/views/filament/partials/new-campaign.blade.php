@php use App\Filament\Resources\Broadcasts\BroadcastResource; @endphp
@if (BroadcastResource::canCreate())
    <a class="kb-btn is-primary kb-new" href="{{ BroadcastResource::getUrl('create') }}" wire:navigate><x-kb.icon name="plus" />New campaign</a>
@endif
