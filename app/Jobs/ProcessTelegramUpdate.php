<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Bot\OnboardingDeliveryException;
use App\Telegram\TelegramWebhookProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * All real update handling happens here on the telegram-interactive queue —
 * the webhook HTTP request only verifies, dedupes and enqueues (spec §9).
 */
class ProcessTelegramUpdate implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(public readonly array $update) {}

    public function handle(TelegramWebhookProcessor $processor): void
    {
        $id = $this->update['update_id'] ?? null;
        if ($id === null) {
            $processor->process($this->update);

            return;
        }
        DB::table('telegram_updates')->insertOrIgnore(['update_id' => $id, 'payload' => json_encode($this->update), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $claimed = DB::table('telegram_updates')->where('update_id', $id)->where('status', 'pending')
            ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->update(['status' => 'processing', 'claimed_at' => now(), 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        try {
            $processor->process($this->update);
            DB::table('telegram_updates')->where('update_id', $id)->update(['status' => 'processed', 'processed_at' => now(), 'available_at' => null, 'updated_at' => now()]);
        } catch (OnboardingDeliveryException $e) {
            $this->handleOnboardingFailure($id, $e);
        } catch (\Throwable $e) {
            DB::table('telegram_updates')->where('update_id', $id)->update(['status' => 'pending', 'updated_at' => now()]);
            throw $e;
        }
    }

    private function handleOnboardingFailure(int $id, OnboardingDeliveryException $failure): void
    {
        // Count actual inbox claims, including scheduler recovery jobs. Queue
        // redelivery alone must not reset the retry budget or the due time.
        $attempt = (int) DB::table('telegram_updates')->where('update_id', $id)->value('attempts');
        $willRetry = $failure->retryable && $attempt < $this->tries;
        $delay = max($failure->retryAfter ?? 0, $this->backoff[min($attempt - 1, count($this->backoff) - 1)]);

        DB::table('telegram_updates')->where('update_id', $id)->update([
            'status' => $willRetry ? 'pending' : 'failed',
            'available_at' => $willRetry ? now()->addSeconds($delay) : null,
            'claimed_at' => null,
            'updated_at' => now(),
        ]);

        Log::warning('telegram.onboarding.reply_failed', [
            'update_id' => $id,
            'message_key' => $failure->messageKey,
            'error_code' => $failure->errorCode,
            'attempt' => $attempt,
            'retry_in_seconds' => $willRetry ? $delay : null,
        ]);

        if ($willRetry) {
            $this->release($delay);

            return;
        }

        $this->fail($failure);
    }
}
