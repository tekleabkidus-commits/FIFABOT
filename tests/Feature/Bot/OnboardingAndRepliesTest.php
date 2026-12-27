<?php

declare(strict_types=1);

use App\Enums\KeywordMatchType;
use App\Jobs\ProcessTelegramUpdate;
use App\Models\KeywordReply;
use App\Models\KeywordReplyTranslation;
use App\Models\User;
use App\Services\Bot\BotMessageCatalog;
use App\Services\Rewards\RewardService;
use App\Services\SettingsService;
use App\Services\Telegram\TelegramRateLimiter;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => $this->seed(SettingsSeeder::class));
afterEach(fn () => Carbon::setTestNow());

it('welcomes people normally when no channel is set, also in production', function () {
    app(SettingsService::class)->set('channel.id', null);
    $this->app->detectEnvironment(fn () => 'production');

    postWebhook(telegramMessageUpdate(7001, '/start'))->assertOk();

    expect(fakeTelegram()->lastSentTo(7001)['params']['text'])->toContain('Welcome');
});

it('keeps a chat open for the team when only the catch-all rule answered', function () {
    $any = KeywordReply::factory()->create(['match_type' => KeywordMatchType::Any, 'keywords' => ['*'], 'is_active' => true]);
    KeywordReplyTranslation::factory()->for($any)->create(['reply_text' => 'We got your message']);

    postWebhook(telegramMessageUpdate(7002, 'where is my deposit'))->assertOk();

    expect(fakeTelegram()->lastSentTo(7002)['params']['text'])->toBe('We got your message')
        ->and(User::query()->where('tg_chat_id', 7002)->first()->support_status)->toBe('open');
});

it('credits the inviter when the friend wrote something before pressing Start', function () {
    $inviter = User::factory()->create();

    postWebhook(telegramMessageUpdate(7003, 'hello'))->assertOk();
    postWebhook(telegramMessageUpdate(7003, "/start ref_{$inviter->id}"))->assertOk();

    $friend = User::query()->where('tg_chat_id', 7003)->first();
    expect($friend->referred_by_user_id)->toBe($inviter->id);

    // First touch stays: a later link changes nothing.
    $other = User::factory()->create();
    postWebhook(telegramMessageUpdate(7003, "/start ref_{$other->id}"))->assertOk();
    expect($friend->refresh()->referred_by_user_id)->toBe($inviter->id);
});

it('sends the whole withdrawal history as one message in Addis time', function () {
    $this->travelTo(Carbon::parse('2026-10-06 23:30:00', 'UTC'));
    app(SettingsService::class)->set('rewards.enabled', true);
    app(SettingsService::class)->set('rewards.withdrawals_enabled', true);
    app(SettingsService::class)->set('channel.id', -100123);
    $user = User::factory()->inChannel()->create(['tg_chat_id' => 7004]);
    fakeTelegram()->setMembership(7004, 'member');
    $rewards = app(RewardService::class);
    $rewards->adjust($user, 100, 'test credit');

    foreach (['CODE-A', 'CODE-B'] as $code) {
        DB::table('promo_codes')->insert(['code_ciphertext' => Crypt::encryptString($code), 'code_hash' => hash('sha256', $code), 'denomination_cents' => 5000, 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);
        expect($rewards->redeem($user, 50, 'telegram:'.$code)['status'])->toBe('issued');
        $this->travel(2)->minutes();
    }

    postWebhook(telegramCallbackUpdate(7004, 'rewards:history'))->assertOk();

    $sent = fakeTelegram()->sentTo(7004);
    expect($sent)->toHaveCount(1)
        ->and($sent[0]['params']['text'])->toContain('CODE-A')->toContain('CODE-B')->toContain('07 Oct 2026, 02:30');
});

it('tells workers exactly how long to wait for the next send slot', function () {
    Carbon::setTestNow('2026-08-17 12:00:00');
    app(SettingsService::class)->set('telegram.send_rate', 4);
    $limiter = app(TelegramRateLimiter::class);
    $reserve = new ReflectionMethod($limiter, 'reserve');

    expect($reserve->invoke($limiter, null))->toBe(0)
        ->and($reserve->invoke($limiter, null))->toBeGreaterThan(200)->toBeLessThanOrEqual(250);
});

it('does not queue the same waiting update twice', function () {
    Queue::fake();
    $row = ['status' => 'pending', 'attempts' => 0, 'payload' => json_encode(['update_id' => 1]), 'created_at' => now()];
    DB::table('telegram_updates')->insert([...$row, 'update_id' => 1, 'updated_at' => now()]);
    DB::table('telegram_updates')->insert([...$row, 'update_id' => 2, 'updated_at' => now()->subMinutes(5)]);

    $this->artisan('workspace:recover')->assertSuccessful();
    $this->artisan('workspace:recover')->assertSuccessful();

    Queue::assertPushed(ProcessTelegramUpdate::class, 1);
});

it('keeps every bot message short and its required parts in place', function () {
    $all = BotMessageCatalog::all();

    foreach ($all as $key => $message) {
        expect(mb_strlen($message['text']))->toBeLessThan(330, $key)
            ->and($message['description'])->not->toBeEmpty();
    }

    expect($all['withdrawal_issued']['text'])->toContain('{code}')
        ->and($all['history_entry']['text'])->toContain('{code}')
        ->and($all['history']['text'])->toContain('{entries}')
        ->and($all['referral_link']['text'])->toContain('{referral_link}');
});
