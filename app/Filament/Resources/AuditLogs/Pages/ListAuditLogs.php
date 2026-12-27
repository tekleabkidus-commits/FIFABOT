<?php

namespace App\Filament\Resources\AuditLogs\Pages;

use App\Filament\Resources\AuditLogs\AuditLogResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    public function getTitle(): string
    {
        return 'Activity log';
    }

    public function getSubheading(): string
    {
        return 'Every change your team makes.';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
