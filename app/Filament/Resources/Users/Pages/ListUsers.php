<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Services\DashboardMetrics;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getTitle(): string
    {
        return 'People';
    }

    public function getSubheading(): string
    {
        $kpis = app(DashboardMetrics::class)->kpis();

        return number_format($kpis['total']).' people use your bot. '.number_format($kpis['active_7d']).' were active this week.';
    }
}
