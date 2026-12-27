<?php

namespace App\Filament\Resources\TrackingLinks\Pages;

use App\Filament\Concerns\PlainFormPage;
use App\Filament\Resources\TrackingLinks\TrackingLinkResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTrackingLink extends CreateRecord
{
    use PlainFormPage;

    protected static string $resource = TrackingLinkResource::class;
}
