<?php

declare(strict_types=1);

namespace App\Services\Bot;

use App\Services\Telegram\TelegramResponse;
use RuntimeException;

/** A failed primary onboarding reply must not acknowledge the inbox update. */
final class OnboardingDeliveryException extends RuntimeException
{
    public readonly bool $retryable;

    public readonly ?int $retryAfter;

    public readonly ?int $errorCode;

    public function __construct(public readonly string $messageKey, TelegramResponse $response)
    {
        $this->retryable = $response->retryable();
        $this->retryAfter = $response->retryAfter;
        $this->errorCode = $response->errorCode;

        // Do not copy API response bodies or transport URLs into failed-job logs.
        parent::__construct('Telegram '.$messageKey.' reply failed ('.($response->errorCode ?? 'network').').');
    }
}
