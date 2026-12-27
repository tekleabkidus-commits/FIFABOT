<?php

declare(strict_types=1);

namespace App\Filament\Resources\Broadcasts\Pages;

use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Models\Broadcast;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListBroadcasts extends ListRecords
{
    protected static string $resource = BroadcastResource::class;

    public function getTitle(): string
    {
        return 'Campaigns';
    }

    public function getSubheading(): string
    {
        return 'Everything you sent, or are about to send.';
    }

    public function getTabs(): array
    {
        $counts = Broadcast::query()->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');
        $tab = fn (string $label, array $statuses): Tab => Tab::make($label)
            ->badge(($total = (int) $counts->only($statuses)->sum()) === 0 ? null : $total)
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $statuses));

        return [
            'all' => Tab::make('All'),
            'active' => $tab('Sending', ['preparing', 'sending', 'paused']),
            'scheduled' => $tab('Scheduled', ['scheduled']),
            'draft' => $tab('Drafts', ['draft']),
            'completed' => $tab('Sent', ['completed']),
        ];
    }
}
