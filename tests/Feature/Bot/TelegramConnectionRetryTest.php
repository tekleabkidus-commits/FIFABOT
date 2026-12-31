<?php

declare(strict_types=1);

use App\Services\Telegram\HttpTelegramClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(fn () => Sleep::fake());

/** Fails the first $failures requests with $error, then answers like Telegram. */
function fakeFlakyTelegram(int $failures, string $error): stdClass
{
    $state = (object) ['calls' => 0];

    Http::fake(function () use ($state, $failures, $error) {
        $state->calls++;

        if ($state->calls <= $failures) {
            throw new ConnectionException($error);
        }

        return Http::response(['ok' => true, 'result' => ['message_id' => 7]]);
    });

    return $state;
}

function flakyClient(): HttpTelegramClient
{
    return new HttpTelegramClient('123:SECRET', 'https://telegram.test');
}

it('retries a reset handshake so the reply still goes out', function () {
    $state = fakeFlakyTelegram(1, 'cURL error 35: Recv failure: Connection reset by peer');

    expect(flakyClient()->sendText(42, 'hello')->successful())->toBeTrue()
        ->and($state->calls)->toBe(2);
});

it('gives up after three attempts and never exposes the token', function () {
    $state = fakeFlakyTelegram(9, 'cURL error 35: reset for https://telegram.test/bot123:SECRET/sendMessage');

    $response = flakyClient()->sendText(42, 'hello');

    expect($response->successful())->toBeFalse()
        ->and($response->description)->not->toContain('123:SECRET')
        ->and($state->calls)->toBe(3);
});

it('does not retry errors where Telegram may already have delivered the message', function (string $error) {
    $state = fakeFlakyTelegram(9, $error);

    expect(flakyClient()->sendText(42, 'hello')->successful())->toBeFalse()
        ->and($state->calls)->toBe(1);
})->with([
    'timeout' => 'cURL error 28: Operation timed out',
    'dropped mid-request' => 'cURL error 56: Recv failure: Connection reset by peer',
]);
