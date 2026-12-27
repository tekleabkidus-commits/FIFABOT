<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MessageDirection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Support and delivery numbers for the panel, always from recorded outcomes.
 * The scans are cached: on a 2M-row ledger they cost most of a second.
 */
final class WorkspaceMetrics
{
    private const CACHE_SECONDS = 300;

    private const BADGE_CACHE_SECONDS = 15;

    /** People whose conversation still needs an answer (sidebar badge). */
    public function openConversations(): int
    {
        return (int) Cache::remember('workspace:open_conversations', self::BADGE_CACHE_SECONDS,
            fn (): int => User::query()->whereIn('support_status', ['open', 'pending'])->count());
    }

    public function forgetOpenConversations(): void
    {
        Cache::forget('workspace:open_conversations');
    }

    /** Share of the last 30 days' conversations whose latest message got an answer. */
    public function replyRate(): ?int
    {
        $rate = Cache::remember('workspace:reply_rate', self::CACHE_SECONDS, function (): int {
            $conversations = DB::table('telegram_messages')
                ->where('sent_at', '>=', now()->subDays(30))
                ->groupBy('user_id')
                ->selectRaw('max(sent_at) filter (where direction = ?) as asked, max(sent_at) filter (where direction = ?) as answered', [
                    MessageDirection::Inbound->value, MessageDirection::AdminOutbound->value,
                ]);

            $totals = DB::query()->fromSub($conversations, 'c')->whereNotNull('asked')
                ->selectRaw('count(*) as total, count(*) filter (where answered >= asked) as replied')->first();

            return (int) $totals->total === 0 ? -1 : (int) round($totals->replied / $totals->total * 100);
        });

        return $rate < 0 ? null : (int) $rate;
    }

    /**
     * Campaign messages delivered per Addis day, quiet days included.
     *
     * @return array<string, int> date => deliveries
     */
    public function dailyDeliveries(int $days): array
    {
        return Cache::remember("workspace:deliveries:{$days}", self::CACHE_SECONDS, function () use ($days): array {
            $tz = (string) config('app.display_timezone');
            $start = CarbonImmutable::now($tz)->subDays($days - 1)->startOfDay();

            $counts = DB::table('broadcast_recipients')
                ->where('status', 'sent')
                ->where('sent_at', '>=', $start->utc())
                ->selectRaw("(sent_at AT TIME ZONE 'UTC' AT TIME ZONE ?)::date as day, count(*) as total", [$tz])
                ->groupBy('day')
                ->pluck('total', 'day');

            $series = [];

            for ($i = 0; $i < $days; $i++) {
                $date = $start->addDays($i)->toDateString();
                $series[$date] = (int) ($counts[$date] ?? 0);
            }

            return $series;
        });
    }
}
