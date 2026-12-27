<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\HasPeriod;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Broadcast;
use App\Services\DashboardMetrics;
use App\Services\WorkspaceMetrics;
use App\Services\WorkspaceTasks;
use Filament\Pages\Page;
use Filament\Panel;

class Home extends Page
{
    use HasPeriod;

    protected string $view = 'filament.pages.home';

    protected static ?string $slug = 'home';

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public function getTitle(): string
    {
        return 'Home';
    }

    public function getHeading(): string
    {
        $now = now()->timezone(config('app.display_timezone'));
        $greeting = match (true) {
            $now->hour < 12 => 'Good morning',
            $now->hour < 18 => 'Good afternoon',
            default => 'Good evening',
        };

        return $greeting.', '.str(auth()->user()->name)->before(' ');
    }

    public function getSubheading(): string
    {
        return now()->timezone(config('app.display_timezone'))->format('l, j F');
    }

    protected function getViewData(): array
    {
        $growth = app(DashboardMetrics::class);
        $metrics = app(WorkspaceMetrics::class);

        return [
            'tasks' => app(WorkspaceTasks::class)->for(auth()->user()),
            'kpis' => $growth->kpis(),
            'replyRate' => $metrics->replyRate(),
            'joins' => $growth->dailyJoins($this->period),
            'deliveries' => $metrics->dailyDeliveries($this->period),
            'campaigns' => Broadcast::query()->latest()->limit(5)->get(),
            'tz' => config('app.display_timezone'),
            'urls' => [
                'people' => UserResource::getUrl(),
                'inbox' => Inbox::getUrl(),
                'campaigns' => BroadcastResource::getUrl(),
            ],
        ];
    }
}
