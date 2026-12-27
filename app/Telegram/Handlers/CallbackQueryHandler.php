<?php

declare(strict_types=1);

namespace App\Telegram\Handlers;

use App\Enums\BotLanguage;
use App\Enums\MenuActionType;
use App\Models\Broadcast;
use App\Models\ButtonClick;
use App\Models\MenuItem;
use App\Models\User;
use App\Services\Bot\BotLocaleResolver;
use App\Services\Bot\BotMessageSender;
use App\Services\Bot\BotMessageService;
use App\Services\Bot\MenuRenderer;
use App\Services\Bot\UserService;
use App\Services\Bot\WelcomeService;
use App\Services\Rewards\RewardService;
use App\Services\SettingsService;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramMembershipService;
use App\Telegram\CallbackAction;
use App\Telegram\CallbackActionType;
use App\Telegram\CallbackData;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Callback queries (spec §9): validate the payload, then act. Telegram's
 * spinner is ALWAYS answered — even for hostile or stale payloads.
 */
final class CallbackQueryHandler
{
    public function __construct(
        private readonly UserService $users,
        private readonly TelegramClient $client,
        private readonly TelegramMembershipService $membership,
        private readonly WelcomeService $welcome,
        private readonly MenuRenderer $menus,
        private readonly BotLocaleResolver $locale,
        private readonly BotMessageSender $sender,
        private readonly BotMessageService $botMessages,
        private readonly SettingsService $settings,
        private readonly RewardsBotHandler $rewardBot,
        private readonly RewardService $rewards,
    ) {}

    public function handle(array $callbackQuery): void
    {
        $callbackId = (string) ($callbackQuery['id'] ?? '');
        $from = $callbackQuery['from'] ?? null;

        if ($callbackId === '' || ! is_array($from)) {
            return;
        }

        [$user] = $this->users->upsertFromTelegram($from);
        $this->users->recordActivity($user);

        $data = $callbackQuery['data'] ?? null;
        if (is_string($data) && str_starts_with($data, 'rewards:')) {
            if (($callbackQuery['message']['chat']['type'] ?? null) !== 'private') {
                $this->client->answerCallbackQuery($callbackId);

                return;
            }
            $this->rewardBot->handle($user, $callbackId, $data);

            return;
        }
        $action = CallbackData::parse($data);

        if ($action === null) {
            // Unknown/hostile payload: release the spinner, log, do nothing else.
            Log::info('telegram.callback.invalid', ['user_id' => $user->id]);
            $this->client->answerCallbackQuery($callbackId);

            return;
        }

        try {
            $this->dispatch($user, $action, $callbackId);
        } catch (Throwable $e) {
            // Never leave a spinner hanging, whatever went wrong.
            $this->client->answerCallbackQuery($callbackId);

            throw $e;
        }
    }

    private function dispatch(User $user, CallbackAction $action, string $callbackId): void
    {
        match ($action->type) {
            CallbackActionType::Menu => $this->handleMenu($user, $action->menuItemId, $callbackId),
            CallbackActionType::JoinCheck => $this->handleJoinCheck($user, $callbackId),
            CallbackActionType::BroadcastButton => $this->handleBroadcastButton($user, $action, $callbackId),
            CallbackActionType::InviteShow => $this->handleInviteShow($user, $callbackId),
        };
    }

    private function handleMenu(User $user, int $menuItemId, string $callbackId): void
    {
        $lang = $this->locale->resolve($user);

        if (! $this->membership->isMember($user)) {
            $this->client->answerCallbackQuery($callbackId);
            $this->welcome->sendJoinGate($user);

            return;
        }

        if ($menuItemId === MenuRenderer::ROOT) {
            $this->client->answerCallbackQuery($callbackId);
            $this->botMessages->send($user, 'main_menu', markup: $this->menus->rootKeyboard($lang));

            return;
        }

        $item = MenuItem::query()->where('is_active', true)->with('translations')->find($menuItemId);

        if ($item === null) {
            $this->client->answerCallbackQuery(
                $callbackId,
                $this->locale->uiText('option_unavailable', $lang),
            );

            return;
        }

        $this->client->answerCallbackQuery($callbackId);

        match ($item->action_type) {
            MenuActionType::Reply => $this->sendReply($user, $item, $lang),
            MenuActionType::Submenu => $this->sender->sendToUser(
                $user,
                $this->locale->pickTranslation($item->translations, $lang)?->label
                    ?? $this->locale->uiText('menu_prompt', $lang),
                replyMarkup: $this->menus->submenuKeyboard($item, $lang),
            ),
            // URL/Web App/Invite actions render as their own button kinds, not
            // menu: callbacks — a menu: callback here is stale/hostile. Ignore
            // (the spinner was already answered above).
            MenuActionType::Url, MenuActionType::Webapp, MenuActionType::Invite => null,
        };
    }

    private function sendReply(User $user, MenuItem $item, BotLanguage $lang): void
    {
        $translation = $this->locale->pickTranslation($item->translations, $lang);

        if ($translation === null || ($translation->reply_text === null && $item->media_file_id === null)) {
            return;
        }

        $this->sender->sendToUser($user, $translation->reply_text, $item->mediaFile);
    }

    private function handleJoinCheck(User $user, string $callbackId): void
    {
        $lang = $this->locale->resolve($user);

        if ($this->membership->isMember($user, forceRefresh: true, allowStaleOnError: false)) {
            $this->client->answerCallbackQuery($callbackId, $this->locale->uiText('joined_ok', $lang));
            $this->rewards->qualify($user);
            $this->welcome->sendWelcome($user);

            return;
        }

        $this->client->answerCallbackQuery(
            $callbackId,
            $this->locale->uiText('not_member_yet', $lang),
            showAlert: true,
        );
    }

    private function handleBroadcastButton(User $user, CallbackAction $action, string $callbackId): void
    {
        $broadcast = Broadcast::query()->find($action->broadcastId);
        $button = $broadcast?->buttons()->whereKey($action->buttonId)->first();

        if ($broadcast !== null && $button !== null) {
            ButtonClick::query()->create([
                'user_id' => $user->id,
                'broadcast_id' => $broadcast->id,
                'button_id' => $button->id,
                'clicked_at' => now(),
            ]);
        }

        $this->client->answerCallbackQuery($callbackId);
    }

    /**
     * Referral-lite (spec §5.6): personal ref_<user_id> deep link with
     * per-language share text. No wallet, no rewards, no accounting.
     */
    private function handleInviteShow(User $user, string $callbackId): void
    {
        $lang = $this->locale->resolve($user);
        $features = (array) $this->settings->get('features', []);

        if (! (bool) ($features['referrals'] ?? true)) {
            $this->client->answerCallbackQuery($callbackId, $this->locale->uiText('option_unavailable', $lang));

            return;
        }

        if ($this->rewards->enabled()) {
            $this->rewardBot->handle($user, $callbackId, 'rewards:referral');

            return;
        }

        $botUsername = (string) config('telegram.bot_username');
        $link = 'https://t.me/'.$botUsername.'?start=ref_'.$user->id;

        $this->client->answerCallbackQuery($callbackId);
        $this->sender->sendToUser(
            $user,
            str_replace(':link', $link, $this->locale->uiText('invite_text', $lang)),
        );
    }
}
