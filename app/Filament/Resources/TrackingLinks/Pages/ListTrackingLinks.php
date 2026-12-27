<?php

namespace App\Filament\Resources\TrackingLinks\Pages;

use App\Filament\Resources\TrackingLinks\TrackingLinkResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTrackingLinks extends ListRecords
{
    protected static string $resource = TrackingLinkResource::class;

    public function getTitle(): string
    {
        return 'Tracking links';
    }

    public function getSubheading(): string
    {
        return 'See which ads and channels bring people.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New link'),
        ];
    }
}
