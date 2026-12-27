<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BroadcastStatus;
use App\Filament\Pages\DeliveryCenter;
use App\Filament\Pages\Inbox;
use App\Filament\Pages\PromoInventory;
use App\Filament\Pages\RewardWithdrawals;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Models\Admin;
use App\Models\Broadcast;
use App\Services\Broadcasts\AudienceQuery;
use App\Services\Rewards\RewardService;
use Illuminate\Support\Facades\DB;

/** The Home to-do list: only things that need a person, most urgent first. */
final class WorkspaceTasks
{
    /** Warn while a reward amount still has this many codes or fewer. */
    private const LOW_STOCK = 10;

    private const FAILURE_WINDOW_DAYS = 7;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly WorkspaceMetrics $metrics,
        private readonly RewardService $rewards,
        private readonly AudienceQuery $audience,
    ) {}

    /** @return list<array{tone: string, icon: string, title: string, detail: string, action: string, url: string}> */
    public function for(Admin $admin): array
    {
        return array_values(array_filter([
            ...($admin->isOwner() ? $this->setup() : []),
            $this->conversations(),
            $this->approvals(),
            $this->failures(),
            ...($admin->isOwner() ? $this->rewardTasks() : []),
        ]));
    }

    /** @return list<?array<string, string>> */
    private function setup(): array
    {
        $gateIsOn = (bool) $this->settings->get('rewards.require_channel', true);

        return [
            blank(config('telegram.bot_token'))
                ? $this->task('danger', 'exclamation-triangle', 'The bot is not connected', 'Add TELEGRAM_BOT_TOKEN to the server environment.', 'Settings', Settings::getUrl())
                : null,
            $gateIsOn && blank($this->settings->get('channel.id'))
                ? $this->task('warning', 'hashtag', 'Add your Telegram channel', 'Until then nobody is asked to join it, and referrals are not paid.', 'Add channel', Settings::getUrl())
                : null,
        ];
    }

    /** @return ?array<string, string> */
    private function conversations(): ?array
    {
        $open = $this->metrics->openConversations();

        return $open === 0 ? null : $this->task('success', 'chat-bubble-left-right',
            $open === 1 ? '1 person is waiting for a reply' : number_format($open).' people are waiting for a reply',
            'Their chats are marked open in your inbox.', 'Open inbox', Inbox::getUrl());
    }

    /** @return ?array<string, string> */
    private function approvals(): ?array
    {
        $threshold = (int) $this->settings->get('campaigns.approval_threshold', 1000);

        $waiting = Broadcast::query()->where('status', BroadcastStatus::Scheduled)->whereNull('approved_at')
            ->orderBy('scheduled_at')->limit(10)->get()
            ->filter(fn (Broadcast $campaign): bool => $this->audience->estimatedCount($campaign->audience_filter) >= $threshold);

        return $waiting->isEmpty() ? null : $this->task('warning', 'check-badge',
            $waiting->count() === 1 ? $waiting->first()->displayName().' needs approval' : $waiting->count().' campaigns need approval',
            'They will not send until an Owner approves them.', 'Review', BroadcastResource::getUrl('index', ['tab' => 'scheduled']));
    }

    /** @return ?array<string, string> */
    private function failures(): ?array
    {
        $failed = (int) Broadcast::query()->where('created_at', '>=', now()->subDays(self::FAILURE_WINDOW_DAYS))->sum('failed');
        $stuck = DB::table('telegram_updates')->where('status', 'failed')->count();

        return $failed + $stuck === 0 ? null : $this->task('danger', 'exclamation-circle',
            number_format($failed + $stuck).($failed + $stuck === 1 ? ' message' : ' messages').' failed this week',
            'See why, and retry the ones worth retrying.', 'Open delivery', DeliveryCenter::getUrl());
    }

    /** @return list<?array<string, string>> */
    private function rewardTasks(): array
    {
        if (! $this->rewards->withdrawalsEnabled()) {
            return [];
        }

        $stock = DB::table('promo_codes')->where('status', 'available')->groupBy('denomination_cents')
            ->selectRaw('denomination_cents, count(*) as total')->pluck('total', 'denomination_cents');
        $low = array_filter($this->rewards->denominations(), fn (int $etb): bool => (int) ($stock[$etb * 100] ?? 0) <= self::LOW_STOCK);
        $flagged = DB::table('reward_withdrawals')->where('status', 'flagged')->count();

        return [
            $low === [] ? null : $this->task('warning', 'ticket', 'Promo codes are running low',
                implode(', ', array_map(fn (int $etb): string => $etb.' ETB: '.(int) ($stock[$etb * 100] ?? 0).' left', $low)), 'Add codes', PromoInventory::getUrl()),
            $flagged === 0 ? null : $this->task('warning', 'flag', $flagged === 1 ? '1 withdrawal is flagged' : $flagged.' withdrawals are flagged',
                'Check them before the member contacts you.', 'Review', RewardWithdrawals::getUrl()),
        ];
    }

    /** @return array<string, string> */
    private function task(string $tone, string $icon, string $title, string $detail, string $action, string $url): array
    {
        return compact('tone', 'icon', 'title', 'detail', 'action', 'url');
    }
}
