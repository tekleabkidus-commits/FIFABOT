<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\Pages\BotMessages;
use App\Filament\Pages\Calendar;
use App\Filament\Pages\DeliveryCenter;
use App\Filament\Pages\Home;
use App\Filament\Pages\Inbox;
use App\Filament\Pages\PromoInventory;
use App\Filament\Pages\ReferralReports;
use App\Filament\Pages\Reports;
use App\Filament\Pages\RewardSettings;
use App\Filament\Pages\RewardWallets;
use App\Filament\Pages\RewardWithdrawals;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\Automations\AutomationResource;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Filament\Resources\KeywordReplies\KeywordReplyResource;
use App\Filament\Resources\MenuItems\MenuItemResource;
use App\Filament\Resources\Polls\PollResource;
use App\Filament\Resources\Segments\SegmentResource;
use App\Filament\Resources\TrackingLinks\TrackingLinkResource;
use App\Filament\Resources\Users\UserResource;
use App\Services\WorkspaceMetrics;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;

use function Filament\Support\original_request;

/**
 * The panel's one map: eight sections in the sidebar, each section's screens
 * as tabs on top of the page. Sidebar, tabs, phone bar and search all read it,
 * and every entry disappears for roles that may not open it.
 */
final class Workspace
{
    /** Sections shown in the phone's bottom bar; the rest open under "More". */
    private const PHONE_SECTIONS = ['home', 'inbox', 'campaigns', 'people'];

    /**
     * @return array<string, array{label: string, icon: string, tabs: array<string, class-string>}>
     */
    private static function map(): array
    {
        return [
            'home' => ['label' => 'Home', 'icon' => 'home', 'tabs' => ['Home' => Home::class]],
            'inbox' => ['label' => 'Inbox', 'icon' => 'chat-bubble-left-right', 'tabs' => ['Inbox' => Inbox::class]],
            'campaigns' => ['label' => 'Campaigns', 'icon' => 'megaphone', 'tabs' => [
                'Campaigns' => BroadcastResource::class,
                'Automations' => AutomationResource::class,
                'Calendar' => Calendar::class,
                'Polls' => PollResource::class,
            ]],
            'people' => ['label' => 'People', 'icon' => 'users', 'tabs' => [
                'People' => UserResource::class,
                'Audiences' => SegmentResource::class,
                'Tracking links' => TrackingLinkResource::class,
            ]],
            'bot' => ['label' => 'Bot', 'icon' => 'cpu-chip', 'tabs' => [
                'Messages' => BotMessages::class,
                'Menu buttons' => MenuItemResource::class,
                'Auto replies' => KeywordReplyResource::class,
            ]],
            'rewards' => ['label' => 'Rewards', 'icon' => 'gift', 'tabs' => [
                'Overview' => ReferralReports::class,
                'Promo codes' => PromoInventory::class,
                'Withdrawals' => RewardWithdrawals::class,
                'Wallets' => RewardWallets::class,
                'Setup' => RewardSettings::class,
            ]],
            'reports' => ['label' => 'Reports', 'icon' => 'chart-bar', 'tabs' => ['Reports' => Reports::class]],
            'settings' => ['label' => 'Settings', 'icon' => 'cog-6-tooth', 'tabs' => [
                'General' => Settings::class,
                'Delivery' => DeliveryCenter::class,
                'Team' => AdminResource::class,
                'Activity log' => AuditLogResource::class,
            ]],
        ];
    }

    /**
     * @return array<string, array{label: string, icon: string, url: string, active: bool, badge: ?int, tabs: list<array{label: string, url: string, active: bool}>}>
     */
    public static function sections(): array
    {
        $sections = [];

        foreach (self::map() as $key => $section) {
            $tabs = [];

            foreach ($section['tabs'] as $label => $screen) {
                if ($screen::canAccess()) {
                    $tabs[] = ['label' => $label, 'url' => $screen::getUrl(), 'active' => self::isOpen($screen)];
                }
            }

            if ($tabs === []) {
                continue;
            }

            $sections[$key] = [
                'label' => $section['label'],
                'icon' => $section['icon'],
                'url' => $tabs[0]['url'],
                'active' => in_array(true, array_column($tabs, 'active'), true),
                'badge' => $key === 'inbox' ? (app(WorkspaceMetrics::class)->openConversations() ?: null) : null,
                'tabs' => $tabs,
            ];
        }

        return $sections;
    }

    /** @return array<string, array<string, mixed>> */
    public static function phoneSections(): array
    {
        return array_intersect_key(self::sections(), array_flip(self::PHONE_SECTIONS));
    }

    public static function navigation(NavigationBuilder $builder): NavigationBuilder
    {
        $items = [];

        foreach (self::sections() as $section) {
            $items[] = NavigationItem::make($section['label'])
                ->icon('heroicon-o-'.$section['icon'])
                ->activeIcon('heroicon-s-'.$section['icon'])
                ->url($section['url'])
                ->badge($section['badge'] === null ? null : (string) $section['badge'])
                ->isActiveWhen(fn (): bool => $section['active']);
        }

        return $builder->items($items);
    }

    /** @param  class-string  $screen */
    private static function isOpen(string $screen): bool
    {
        return original_request()->routeIs(is_subclass_of($screen, Resource::class)
            ? $screen::getRouteBaseName().'.*'
            : $screen::getRouteName());
    }
}
