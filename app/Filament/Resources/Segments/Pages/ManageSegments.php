<?php

namespace App\Filament\Resources\Segments\Pages;

use App\Filament\Resources\Segments\SegmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSegments extends ManageRecords
{
    protected static string $resource = SegmentResource::class;

    public function getTitle(): string
    {
        return 'Audiences';
    }

    public function getSubheading(): string
    {
        return 'Groups of people you send to often.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New audience')->modalHeading('New audience')->createAnother(false)];
    }
}
