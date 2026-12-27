<?php

declare(strict_types=1);

use App\Events\UserJoined;
use App\Jobs\ProcessTelegramUpdate;
use App\Models\MediaFile;
use App\Models\TrackingLink;
use App\Models\User;
use App\Services\Bot\BotMessageService;
use App\Services\Bot\OnboardingDeliveryException;
use App\Services\SettingsService;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramRateLimiter;
use App\Services\Telegram\TelegramResponse;
use App\Telegram\TelegramWebhookProcessor;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    app(SettingsService::class)->set('channel.id', -1003512499500);
    app(SettingsService::class)->set('channel.url', 'https://t.me/fifabot1');
    Carbon::setTestNow('2026-12-15 09:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function processOnboardingUpdate(array $update): ProcessTelegramUpdate
{
    $job = (new ProcessTelegramUpdate($update))->withFakeQueueInteractions();
    $job->handle(app(TelegramWebhookProcessor::class));

    return $job;
}

it('retries a failed primary reply without completing or duplicating the inbound update', function (string $text, string $failure) {
    Event::fake([UserJoined::class]);
    $update = telegramMessageUpdate(9301, $text, updateId: 860001);
    fakeTelegram()->queueResponse(9301, $failure === 'network'
        ? TelegramResponse::networkFailure('temporary connection failure')
        : TelegramResponse::failure(503, 'Service unavailable'));

    processOnboardingUpdate($update)->assertReleased(5)->assertNotFailed();

    $pending = DB::table('telegram_updates')->where('update_id', 860001)->first();
    $user = User::query()->where('tg_chat_id', 9301)->firstOrFail();
    expect($pending->status)->toBe('pending')
        ->and($pending->processed_at)->toBeNull()
        ->and((int) $pending->attempts)->toBe(1)
        ->and($user->telegramMessages()->count())->toBe(1);

    $this->travel(5)->seconds();
    processOnboardingUpdate($update)->assertNotReleased()->assertNotFailed();

    $completed = DB::table('telegram_updates')->where('update_id', 860001)->first();
    expect($completed->status)->toBe('processed')
        ->and($completed->processed_at)->not->toBeNull()
        ->and((int) $completed->attempts)->toBe(2)
        ->and(User::query()->where('tg_chat_id', 9301)->count())->toBe(1)
        ->and($user->telegramMessages()->count())->toBe(1)
        ->and(fakeTelegram()->sentTo(9301))->toHaveCount(2)
        ->and(fakeTelegram()->lastSentTo(9301)['params']['reply_markup']['is_persistent'])->toBeTrue();

    // Redelivery of a completed update must not repeat its successful reply.
    processOnboardingUpdate($update);
    expect(fakeTelegram()->sentTo(9301))->toHaveCount(2);
    // Any first message starts the welcome journey, and a retry never starts it again.
    Event::assertDispatchedTimes(UserJoined::class, 1);
})->with(['/start', '🏠 Start', 'Start', '/menu'])->with(['network', 'server']);

it('retries the join prompt while keeping channel membership mandatory', function () {
    fakeTelegram()->setMembership(9302, 'left');
    fakeTelegram()->queueResponse(9302, TelegramResponse::networkFailure('temporary connection failure'));
    $update = telegramMessageUpdate(9302, '/start', updateId: 860002);

    processOnboardingUpdate($update)->assertReleased(5);
    $this->travel(5)->seconds();
    processOnboardingUpdate($update)->assertNotReleased()->assertNotFailed();

    expect(DB::table('telegram_updates')->where('update_id', 860002)->value('status'))->toBe('processed')
        ->and(User::query()->where('tg_chat_id', 9302)->firstOrFail()->in_channel)->toBeFalse()
        ->and(fakeTelegram()->lastSentTo(9302)['params']['text'])->toContain('join our channel')
        ->and(fakeTelegram()->lastSentTo(9302)['params']['reply_markup']['inline_keyboard'][1][0]['callback_data'])->toBe('join:check');
});

it('defers a long Telegram retry_after and prevents recovery or duplicate jobs sending early', function () {
    fakeTelegram()->queueResponse(9303, TelegramResponse::failure(429, 'retry later', retryAfter: 120));
    $update = telegramMessageUpdate(9303, '/start', updateId: 860003);

    processOnboardingUpdate($update)->assertReleased(120)->assertNotFailed();

    expect(fakeTelegram()->sentTo(9303))->toHaveCount(1)
        ->and(app(TelegramRateLimiter::class)->isPaused())->toBeTrue();

    $this->travel(119)->seconds();
    processOnboardingUpdate($update);
    expect(fakeTelegram()->sentTo(9303))->toHaveCount(1)
        ->and((int) DB::table('telegram_updates')->where('update_id', 860003)->value('attempts'))->toBe(1);

    Queue::fake([ProcessTelegramUpdate::class]);
    $this->artisan('workspace:recover')->assertSuccessful();
    Queue::assertNotPushed(ProcessTelegramUpdate::class);

    $this->travel(1)->seconds();
    $this->artisan('workspace:recover')->assertSuccessful();
    Queue::assertPushed(ProcessTelegramUpdate::class, fn ($job) => $job->update['update_id'] === 860003);
    processOnboardingUpdate($update)->assertNotReleased()->assertNotFailed();

    expect(DB::table('telegram_updates')->where('update_id', 860003)->value('status'))->toBe('processed')
        ->and(fakeTelegram()->sentTo(9303))->toHaveCount(2);
});

it('respects an existing shared flood-control pause without making another API request', function () {
    app(TelegramRateLimiter::class)->pause(120);

    processOnboardingUpdate(telegramMessageUpdate(9304, '/start', updateId: 860004))
        ->assertReleased(120)->assertNotFailed();

    expect(fakeTelegram()->sentTo(9304))->toHaveCount(0)
        ->and(DB::table('telegram_updates')->where('update_id', 860004)->value('status'))->toBe('pending');
});

it('quarantines permanent primary reply failures without retrying or logging response content', function (int $code) {
    fakeTelegram()->queueResponse(9305, TelegramResponse::failure($code, 'private transport details must not be copied'));
    $update = telegramMessageUpdate(9305, '/start', updateId: 860005);

    $job = processOnboardingUpdate($update);
    $job->assertNotReleased()->assertFailedWith(OnboardingDeliveryException::class);

    expect(DB::table('telegram_updates')->where('update_id', 860005)->value('status'))->toBe('failed')
        ->and($job->job->failedWith->getMessage())->not->toContain('private transport details')
        ->and(User::query()->where('tg_chat_id', 9305)->firstOrFail()->blocked_bot)->toBe($code === 403);

    processOnboardingUpdate($update);
    expect(fakeTelegram()->sentTo(9305))->toHaveCount(1);
})->with([400, 401, 403]);

it('stops retrying a primary reply after the durable attempt budget is exhausted', function () {
    fakeTelegram()->queueResponse(9306, TelegramResponse::networkFailure('temporary connection failure'), times: 3);
    $update = telegramMessageUpdate(9306, '/start', updateId: 860006);

    processOnboardingUpdate($update)->assertReleased(5);
    $this->travel(5)->seconds();
    processOnboardingUpdate($update)->assertReleased(30);
    $this->travel(30)->seconds();
    processOnboardingUpdate($update)->assertNotReleased()->assertFailedWith(OnboardingDeliveryException::class);

    expect(DB::table('telegram_updates')->where('update_id', 860006)->value('status'))->toBe('failed')
        ->and((int) DB::table('telegram_updates')->where('update_id', 860006)->value('attempts'))->toBe(3)
        ->and(User::query()->where('tg_chat_id', 9306)->firstOrFail()->telegramMessages()->count())->toBe(1);

    Queue::fake([ProcessTelegramUpdate::class]);
    $this->artisan('workspace:recover')->assertSuccessful();
    Queue::assertNotPushed(ProcessTelegramUpdate::class);
});

it('does not resend a successful welcome when the optional promotion fails', function (string $failure) {
    app(BotMessageService::class)->set('referral_promo', ['text' => 'Optional referral promotion', 'enabled' => true]);
    fakeTelegram()->queueResponse(9307, TelegramResponse::success(['message_id' => 4001]));
    fakeTelegram()->queueResponse(9307, $failure === 'network'
        ? TelegramResponse::networkFailure('temporary connection failure')
        : TelegramResponse::failure(429, 'retry later', retryAfter: 120));
    $update = telegramMessageUpdate(9307, '/start', updateId: 860007);

    processOnboardingUpdate($update)->assertNotReleased()->assertNotFailed();
    processOnboardingUpdate($update);

    expect(DB::table('telegram_updates')->where('update_id', 860007)->value('status'))->toBe('processed')
        ->and(fakeTelegram()->sentTo(9307))->toHaveCount(2)
        ->and(fakeTelegram()->sentTo(9307)[0]['params']['text'])->toContain('Welcome to FIFA Bot')
        ->and(fakeTelegram()->sentTo(9307)[1]['params']['text'])->toBe('Optional referral promotion');
})->with(['network', 'rate limit']);

it('does not replay the primary welcome when the optional promotion throws', function () {
    app(BotMessageService::class)->set('referral_promo', ['text' => 'Optional referral promotion', 'enabled' => true]);
    $client = Mockery::mock(TelegramClient::class);
    $client->shouldReceive('getChatMember')->once()->andReturn(TelegramResponse::success(['status' => 'member']));
    $client->shouldReceive('sendText')->once()->withArgs(fn ($chatId, $text) => $chatId === 9309 && str_contains($text, 'Welcome to FIFA Bot'))
        ->andReturn(TelegramResponse::success(['message_id' => 4002]));
    $client->shouldReceive('sendText')->once()->withArgs(fn ($chatId, $text) => $chatId === 9309 && $text === 'Optional referral promotion')
        ->andThrow(new RuntimeException('temporary optional-send exception'));
    app()->instance(TelegramClient::class, $client);
    $update = telegramMessageUpdate(9309, '/start', updateId: 860009);

    processOnboardingUpdate($update)->assertNotReleased()->assertNotFailed();
    processOnboardingUpdate($update);

    expect(DB::table('telegram_updates')->where('update_id', 860009)->value('status'))->toBe('processed');
});

it('defers a rate-limited welcome image instead of immediately falling back to another API call', function () {
    Storage::fake();
    $media = MediaFile::factory()->create();
    Storage::put($media->path, 'test image fixture');
    app(SettingsService::class)->set('welcome.media_file_id', $media->id);
    fakeTelegram()->queueResponse(9308, TelegramResponse::failure(429, 'retry later', retryAfter: 120));

    processOnboardingUpdate(telegramMessageUpdate(9308, '/start', updateId: 860008))->assertReleased(120);

    expect(fakeTelegram()->sentTo(9308))->toHaveCount(1)
        ->and(fakeTelegram()->lastSentTo(9308)['method'])->toBe('sendPhoto')
        ->and(DB::table('telegram_updates')->where('update_id', 860008)->value('status'))->toBe('pending');
});

it('counts a tracked or invited join once when its first Start reply has to be retried', function () {
    Event::fake([UserJoined::class]);
    $link = TrackingLink::factory()->create(['code' => 'derby', 'is_active' => true, 'joins_count' => 0]);
    $inviter = User::factory()->create();

    foreach ([9310 => 'derby', 9311 => 'ref_'.$inviter->id] as $chatId => $payload) {
        fakeTelegram()->queueResponse($chatId, TelegramResponse::networkFailure('temporary connection failure'));
        $update = telegramMessageUpdate($chatId, '/start '.$payload, updateId: 860000 + $chatId);
        processOnboardingUpdate($update)->assertReleased(5);
        $this->travel(5)->seconds();
        processOnboardingUpdate($update)->assertNotReleased()->assertNotFailed();
    }

    expect($link->refresh()->joins_count)->toBe(1)
        ->and(User::query()->where('tg_chat_id', 9310)->firstOrFail()->source)->toBe('derby')
        ->and(User::query()->where('tg_chat_id', 9311)->firstOrFail()->referred_by_user_id)->toBe($inviter->id);
    Event::assertDispatchedTimes(UserJoined::class, 2);
});

it('leaves a retry that is still waiting in the queue to that queue', function () {
    fakeTelegram()->queueResponse(9312, TelegramResponse::networkFailure('temporary connection failure'));
    processOnboardingUpdate(telegramMessageUpdate(9312, '/start', updateId: 860012))->assertReleased(5);
    Queue::fake([ProcessTelegramUpdate::class]);

    $this->travel(30)->seconds();
    $this->artisan('workspace:recover')->assertSuccessful();
    Queue::assertNotPushed(ProcessTelegramUpdate::class);

    // The queued retry was lost: the scheduler takes over.
    $this->travel(2)->minutes();
    $this->artisan('workspace:recover')->assertSuccessful();
    Queue::assertPushed(ProcessTelegramUpdate::class, 1);
});
