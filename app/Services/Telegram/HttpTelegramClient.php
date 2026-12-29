<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Sleep;

/**
 * Production Telegram Bot API client. The bot token appears only in the
 * request URL and is scrubbed from every log line and error message.
 */
final class HttpTelegramClient implements TelegramClient
{
    private const TIMEOUT_SECONDS = 15;

    private const CONNECT_ATTEMPTS = 3;

    private const CONNECT_RETRY_DELAY_MS = 200;

    /** cURL: 6 DNS, 7 connect, 35 TLS handshake. All fail before the request is sent. */
    private const UNSENT_CURL_ERRORS = [6, 7, 35];

    public function __construct(
        private readonly string $token,
        private readonly string $baseUrl,
    ) {}

    public function sendText(int $chatId, string $text, ?array $replyMarkup = null, ?string $parseMode = null): TelegramResponse
    {
        return $this->call('sendMessage', array_filter([
            'chat_id' => $chatId,
            'text' => $text,
            'reply_markup' => $replyMarkup,
            'parse_mode' => $parseMode,
        ], fn ($v) => $v !== null));
    }

    public function sendPhoto(int $chatId, string $photo, ?string $caption = null, ?array $replyMarkup = null, ?string $parseMode = null): TelegramResponse
    {
        return $this->sendMedia('sendPhoto', 'photo', $chatId, $photo, $caption, $replyMarkup, $parseMode);
    }

    public function sendVideo(int $chatId, string $video, ?string $caption = null, ?array $replyMarkup = null, ?string $parseMode = null): TelegramResponse
    {
        return $this->sendMedia('sendVideo', 'video', $chatId, $video, $caption, $replyMarkup, $parseMode);
    }

    public function sendAnimation(int $chatId, string $animation, ?string $caption = null, ?array $replyMarkup = null, ?string $parseMode = null): TelegramResponse
    {
        return $this->sendMedia('sendAnimation', 'animation', $chatId, $animation, $caption, $replyMarkup, $parseMode);
    }

    public function sendPoll(int $chatId, string $question, array $options, bool $isAnonymous = true): TelegramResponse
    {
        return $this->call('sendPoll', [
            'chat_id' => $chatId,
            'question' => $question,
            'options' => array_map(fn (string $o) => ['text' => $o], array_values($options)),
            'is_anonymous' => $isAnonymous,
        ]);
    }

    public function answerCallbackQuery(string $callbackQueryId, ?string $text = null, bool $showAlert = false): TelegramResponse
    {
        return $this->call('answerCallbackQuery', array_filter([
            'callback_query_id' => $callbackQueryId,
            'text' => $text,
            'show_alert' => $showAlert ?: null,
        ], fn ($v) => $v !== null));
    }

    public function getChatMember(int|string $chatId, int $userId): TelegramResponse
    {
        return $this->call('getChatMember', ['chat_id' => $chatId, 'user_id' => $userId]);
    }

    public function editMessageText(int $chatId, int $messageId, string $text, ?array $replyMarkup = null, ?string $parseMode = null): TelegramResponse
    {
        return $this->call('editMessageText', array_filter([
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'reply_markup' => $replyMarkup,
            'parse_mode' => $parseMode,
        ], fn ($v) => $v !== null));
    }

    public function editMessageReplyMarkup(int $chatId, int $messageId, ?array $replyMarkup = null): TelegramResponse
    {
        return $this->call('editMessageReplyMarkup', array_filter([
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => $replyMarkup,
        ], fn ($v) => $v !== null));
    }

    public function setWebhook(string $url, string $secret, array $allowedUpdates): TelegramResponse
    {
        return $this->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => $allowedUpdates,
        ]);
    }

    public function getWebhookInfo(): TelegramResponse
    {
        return $this->call('getWebhookInfo');
    }

    public function setMyCommands(array $commands): TelegramResponse
    {
        return $this->call('setMyCommands', ['commands' => $commands, 'scope' => ['type' => 'default']]);
    }

    public function setChatMenuButton(array $menuButton): TelegramResponse
    {
        return $this->call('setChatMenuButton', ['menu_button' => $menuButton]);
    }

    private function sendMedia(string $method, string $field, int $chatId, string $media, ?string $caption, ?array $replyMarkup, ?string $parseMode): TelegramResponse
    {
        $params = array_filter([
            'chat_id' => $chatId,
            'caption' => $caption,
            'reply_markup' => $replyMarkup,
            'parse_mode' => $parseMode,
        ], fn ($v) => $v !== null);

        // Local file → multipart upload; file_id / URL → plain parameter.
        if (is_file($media)) {
            return $this->call($method, $params, uploadField: $field, uploadPath: $media);
        }

        $params[$field] = $media;

        return $this->call($method, $params);
    }

    private function call(string $method, array $params = [], ?string $uploadField = null, ?string $uploadPath = null): TelegramResponse
    {
        $url = "{$this->baseUrl}/bot{$this->token}/{$method}";

        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->send($url, $params, $uploadField, $uploadPath, forceIpv4: $attempt > 1);
                break;
            } catch (ConnectionException $e) {
                if ($attempt < self::CONNECT_ATTEMPTS && $this->failedBeforeSending($e)) {
                    Sleep::for(self::CONNECT_RETRY_DELAY_MS * $attempt)->milliseconds();

                    continue;
                }

                $description = $this->scrub($e->getMessage());
                Log::warning('telegram.api.network_error', ['method' => $method, 'error' => $description]);
                $this->recordLastError($method, null, $description);

                return TelegramResponse::networkFailure($description);
            }
        }

        $json = $response->json();

        if (! is_array($json)) {
            $description = "HTTP {$response->status()} with non-JSON body";
            Log::warning('telegram.api.bad_response', ['method' => $method, 'error' => $description]);

            return $response->status() >= 500
                ? TelegramResponse::networkFailure($description)
                : TelegramResponse::failure($response->status(), $description);
        }

        if (($json['ok'] ?? false) === true) {
            return TelegramResponse::success($json['result'] ?? true);
        }

        $errorCode = (int) ($json['error_code'] ?? $response->status());
        $description = $this->scrub((string) ($json['description'] ?? 'unknown Telegram error'));
        $retryAfter = $json['parameters']['retry_after'] ?? null;

        // 403 (blocked) is business-as-usual at scale; don't spam warnings for it.
        if ($errorCode !== 403) {
            Log::warning('telegram.api.error', [
                'method' => $method,
                'error_code' => $errorCode,
                'description' => $description,
                'retry_after' => $retryAfter,
            ]);
            $this->recordLastError($method, $errorCode, $description);
        }

        return TelegramResponse::failure($errorCode, $description, $retryAfter !== null ? (int) $retryAfter : null);
    }

    /** Retries go over IPv4: Telegram's IPv6 endpoint resets some TLS handshakes. */
    private function send(string $url, array $params, ?string $uploadField, ?string $uploadPath, bool $forceIpv4): Response
    {
        $pending = Http::timeout(self::TIMEOUT_SECONDS);

        if ($forceIpv4) {
            $pending->withOptions(['force_ip_resolve' => 'v4']);
        }

        if ($uploadField === null || $uploadPath === null) {
            return $pending->post($url, $params);
        }

        // Multipart: JSON-ish params must be encoded as strings.
        $multipartParams = array_map(
            fn ($v) => is_array($v) ? json_encode($v) : $v,
            $params,
        );
        $upload = fopen($uploadPath, 'rb');
        try {
            return $pending->attach($uploadField, $upload, basename($uploadPath))->post($url, $multipartParams);
        } finally {
            if (is_resource($upload)) {
                fclose($upload);
            }
        }
    }

    /** Timeouts and mid-request drops are excluded: Telegram may have delivered those. */
    private function failedBeforeSending(ConnectionException $e): bool
    {
        return preg_match('/cURL error (\d+)/', $e->getMessage(), $match) === 1
            && in_array((int) $match[1], self::UNSENT_CURL_ERRORS, true);
    }

    /** Admin-visible health breadcrumb (spec §13); always secret-free. */
    private function recordLastError(string $method, ?int $code, string $description): void
    {
        Redis::set('telegram:last_api_error', json_encode([
            'method' => $method,
            'code' => $code,
            'description' => mb_substr($description, 0, 200),
            'at' => now()->toIso8601String(),
        ]), 'EX', 7 * 86400);
    }

    /** Never let the bot token leak into logs or exceptions (spec §4.7). */
    private function scrub(string $message): string
    {
        return str_replace($this->token, '[REDACTED-TOKEN]', $message);
    }
}
