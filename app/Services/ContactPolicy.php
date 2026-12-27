<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * One gate for every promotional message (campaigns and journeys): consent,
 * topics, quiet hours and the daily limit. Personal support replies and bot
 * answers never pass through here.
 */
final class ContactPolicy
{
    /** Promotions one person can receive per Addis day. Admins and members may choose fewer. */
    public const MAX_DAILY_LIMIT = 20;

    /** Messages held over to the next day are released at this Addis hour, never at midnight. */
    public const MORNING_HOUR = 8;

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Reserve one of today's slots for this delivery.
     *
     * @param  CarbonInterface|null  $heldSince  when the message first became due; one held
     *                                           over from an earlier day waits for the morning
     * @return 'send'|'wait'|'skip'
     */
    public function reserve(User $user, string $key, string $topic = 'general', ?CarbonInterface $heldSince = null): string
    {
        return DB::transaction(function () use ($user, $key, $topic, $heldSince): string {
            $fresh = User::query()->lockForUpdate()->find($user->id);

            if ($fresh === null || $fresh->blocked_bot || ! $fresh->marketing_subscribed) {
                return 'skip';
            }

            if ($fresh->topics && ! in_array($topic, $fresh->topics, true)) {
                return 'skip';
            }

            $now = $this->now();
            $slots = DB::table('contact_send_slots')
                ->where('user_id', $fresh->id)
                ->selectRaw('count(*) filter (where delivery_key = ?) as reserved, count(*) filter (where reserved_at >= ?) as today', [$key, $now->startOfDay()->utc()])
                ->first();

            // A retry keeps the slot it already holds.
            if ((int) $slots->reserved > 0) {
                return 'send';
            }

            if ($this->isQuiet($now)) {
                return 'wait';
            }

            if ($heldSince !== null && $heldSince->lt($now->startOfDay()) && $now->hour < self::MORNING_HOUR) {
                return 'wait';
            }

            if ((int) $slots->today >= min($fresh->daily_message_limit, $this->dailyLimit())) {
                return 'wait';
            }

            DB::table('contact_send_slots')->insert([
                'user_id' => $fresh->id, 'delivery_key' => $key,
                'reserved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return 'send';
        });
    }

    /** When a message answered with "wait" is worth trying again (UTC). */
    public function resumeAt(): CarbonImmutable
    {
        $now = $this->now();

        if ($this->isQuiet($now)) {
            $end = $now->setTime((int) $this->settings->get('messaging.quiet_end'), 0);

            return ($end->lte($now) ? $end->addDay() : $end)->utc();
        }

        $morning = $now->setTime(self::MORNING_HOUR, 0);

        return ($now->lt($morning) ? $morning : $morning->addDay())->utc();
    }

    public function dailyLimit(): int
    {
        return max(1, min(self::MAX_DAILY_LIMIT, (int) $this->settings->get('messaging.daily_limit', self::MAX_DAILY_LIMIT)));
    }

    private function isQuiet(CarbonImmutable $now): bool
    {
        $start = $this->settings->get('messaging.quiet_start');
        $end = $this->settings->get('messaging.quiet_end');

        if ($start === null || $end === null || (int) $start === (int) $end) {
            return false;
        }

        return $start < $end
            ? $now->hour >= $start && $now->hour < $end
            : $now->hour >= $start || $now->hour < $end;
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('app.display_timezone'));
    }
}
