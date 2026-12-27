<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Services\SettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redis;
use RuntimeException;

/**
 * Global send pacing shared by every worker (hard rule 4). Redis answers with
 * the exact time left until the next free slot, so workers sleep precisely
 * that long instead of polling and the configured rate is really reached.
 */
final class TelegramRateLimiter
{
    /** Wake-up overshoot, in ms, that the next slot may absorb. */
    private const SLACK_MS = 5;

    private const MAX_SLEEP_MS = 1000;

    private const ACQUIRE = <<<'LUA'
 local t=tonumber(ARGV[1])
 local pause=tonumber(redis.call('GET',KEYS[1]) or '0')
 local next=tonumber(redis.call('GET',KEYS[2]) or '0')
 local chat=tonumber(redis.call('GET',KEYS[3]) or '0')
 local due=math.max(pause,next,chat)
 if due>t then return math.ceil(due-t) end
 redis.call('PSETEX',KEYS[2],300000,math.max(next,t-tonumber(ARGV[4]))+tonumber(ARGV[2]))
 if ARGV[3]=='1' then redis.call('PSETEX',KEYS[3],300000,t+1000) end
 return 0
 LUA;

    private float $clockStart;

    public function __construct(private readonly SettingsService $settings)
    {
        $this->clockStart = microtime(true);
    }

    private function clock(): int
    {
        return now()->getTimestampMs() + (Carbon::hasTestNow() ? (int) ((microtime(true) - $this->clockStart) * 1000) : 0);
    }

    public function rate(): int
    {
        $ceiling = max(1, (int) config('telegram.send_rate'));

        return max(1, min($ceiling, (int) $this->settings->get('telegram.send_rate', $ceiling)));
    }

    public function tryAcquire(?int $chatId = null): bool
    {
        return $this->reserve($chatId) === 0;
    }

    /** Take the next slot (0), or learn how many milliseconds are left until one opens. */
    private function reserve(?int $chatId): int
    {
        return (int) Redis::eval(self::ACQUIRE, 3, 'telegram:rl:paused_until', 'telegram:rl:next', 'telegram:rl:chat:'.($chatId ?? 'none'), (string) $this->clock(), (string) (1000 / $this->rate()), $chatId === null ? '0' : '1', (string) self::SLACK_MS);
    }

    /** Return a queue delay when a deferred send encounters a global pause. */
    public function acquire(int $maxWaitSeconds = 60, ?int $chatId = null, bool $deferPause = false): ?int
    {
        $deadline = microtime(true) + $maxWaitSeconds;

        while (($wait = $this->reserve($chatId)) > 0) {
            // Check inside the loop: a different worker can announce flood
            // control after this worker starts waiting for an ordinary slot.
            if ($deferPause && ($retryAfter = $this->retryAfter()) > 0) {
                return $retryAfter;
            }

            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Telegram send capacity unavailable');
            }

            usleep(min($wait, self::MAX_SLEEP_MS) * 1000);
        }

        return null;
    }

    public function pause(int $seconds): void
    {
        Redis::eval("local v=tonumber(redis.call('GET',KEYS[1]) or '0'); if tonumber(ARGV[1])>v then redis.call('PSETEX',KEYS[1],ARGV[2],ARGV[1]) end; return 1", 1, 'telegram:rl:paused_until', (string) ($this->clock() + max(1, $seconds) * 1000), (string) ((max(1, $seconds) + 1) * 1000));
    }

    public function isPaused(): bool
    {
        return $this->retryAfter() > 0;
    }

    /** Remaining API flood-control pause, rounded up for a delayed queue retry. */
    public function retryAfter(): int
    {
        $remaining = (int) (Redis::get('telegram:rl:paused_until') ?? 0) - $this->clock();

        return max(0, (int) ceil($remaining / 1000));
    }
}
