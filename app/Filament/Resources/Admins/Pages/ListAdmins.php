<?php

namespace App\Filament\Resources\Admins\Pages;

use App\Filament\Resources\Admins\AdminResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAdmins extends ListRecords
{
    protected static string $resource = AdminResource::class;

    public function getTitle(): string
    {
        return 'Team';
    }

    public function getSubheading(): string
    {
        return 'Who can open this panel, and what they may do.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add person'),
        ];
    }
}
