<?php

declare(strict_types=1);

namespace App\Services\Bot;

use App\Models\User;
use App\Services\SettingsService;
use App\Services\Telegram\TelegramResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Onboarding messages are editable in Bot Content > Bot Messages. */
final class WelcomeService
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly BotLocaleResolver $locale,
        private readonly MenuRenderer $menus,
        private readonly BotMessageService $messages,
    ) {}

    public function sendWelcome(User $user): TelegramResponse
    {
        $lang = $this->locale->resolve($user);
        $response = $this->messages->send($user, 'welcome', markup: $this->menus->replyKeyboard($lang), deferRetry: true);
        $this->requireDelivery('welcome', $response);

        // A best-effort optional second message must never cause the already
        // delivered welcome to be sent again by a retry of the inbox update.
        try {
            if ($this->messages->enabled('referral_promo')
                && (bool) ($this->settings->get('features', [])['referrals'] ?? true)
                && (bool) $this->settings->get('rewards.enabled', true)) {
                $promo = $this->messages->send($user, 'referral_promo', deferRetry: true);
                if (! $promo->successful()) {
                    Log::warning('telegram.onboarding.optional_reply_failed', [
                        'user_id' => $user->id,
                        'message_key' => 'referral_promo',
                        'error_code' => $promo->errorCode,
                    ]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('telegram.onboarding.optional_reply_failed', [
                'user_id' => $user->id,
                'message_key' => 'referral_promo',
                'exception' => $e::class,
            ]);
        }

        return $response;
    }

    public function sendJoinGate(User $user): TelegramResponse
    {
        $lang = $this->locale->resolve($user);
        $rows = [];
        $channelUrl = $this->settings->get('channel.url');

        if (is_string($channelUrl) && $channelUrl !== '') {
            $rows[] = [['text' => $this->locale->uiText('join_button', $lang), 'url' => $channelUrl]];
        }

        $rows[] = [['text' => $this->locale->uiText('joined_check_button', $lang), 'callback_data' => 'join:check']];

        $response = $this->messages->send($user, 'join_gate', markup: ['inline_keyboard' => $rows], deferRetry: true);
        $this->requireDelivery('join_gate', $response);

        return $response;
    }

    private function requireDelivery(string $key, TelegramResponse $response): void
    {
        if (! $response->successful()) {
            throw new OnboardingDeliveryException($key, $response);
        }
    }
}
