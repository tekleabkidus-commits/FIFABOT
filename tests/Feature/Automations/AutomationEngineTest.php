<?php

declare(strict_types=1);

use App\Enums\AutomationDeliveryStatus;
use App\Enums\AutomationUserStatus;
use App\Jobs\SendAutomationStepJob;
use App\Models\Automation;
use App\Models\AutomationStep;
use App\Models\AutomationStepDelivery;
use App\Models\AutomationStepTranslation;
use App\Models\AutomationUserState;
use App\Models\User;
use App\Services\Automations\AutomationEnroller;
use App\Services\Automations\AutomationRunner;
use App\Services\Automations\AutomationStateAdvancer;
use App\Services\Bot\BotLocaleResolver;
use App\Services\Bot\BotMessageSender;
use App\Services\Bot\EmbeddedButtonsRenderer;
use App\Services\Bot\TokenRenderer;
use Database\Seeders\SettingsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
});

afterEach(fn () => Carbon::setTestNow());

function dripAutomation(array $delays = [24, 48], int $cooldownDays = 0): Automation
{
    $automation = Automation::factory()->create(['cooldown_days' => $cooldownDays]);

    foreach ($delays as $i => $delay) {
        $step = AutomationStep::factory()->for($automation)->create([
            'step_no' => $i,
            'delay_hours' => $delay,
        ]);
        AutomationStepTranslation::factory()->create([
            'automation_step_id' => $step->id,
            'text' => 'Step '.$i.' for {first_name}',
        ]);
    }

    return $automation->load('steps');
}

it('enrolls new users in welcome drips exactly once, delayed from the trigger', function () {
    Carbon::setTestNow('2026-08-17 10:00:00');
    dripAutomation([24, 48]);

    postWebhook(telegramMessageUpdate(11001, '/start'));
    postWebhook(telegramMessageUpdate(11001, '/start'));

    $state = AutomationUserState::query()->first();

    expect(AutomationUserState::query()->count())->toBe(1)
        ->and($state->current_step_no)->toBe(0)
        ->and($state->trigger_key)->toBe('user_joined')
        // Step 0 delay is relative to the trigger; delay > 0 ⇒ never an
        // instant second welcome (spec §4.2).
        ->and($state->next_step_at->toDateTimeString())->toBe('2026-08-18 10:00:00');
});

it('does not enroll in paused or stepless automations', function () {
    Automation::factory()->paused()->create();
    Automation::factory()->create(); // active but has no steps

    postWebhook(telegramMessageUpdate(11001, '/start'));

    expect(AutomationUserState::query()->count())->toBe(0);
});

it('sends the due step and schedules the next one relative to it', function () {
    Carbon::setTestNow('2026-08-17 10:00:00');
    $automation = dripAutomation([1, 48]);
    $user = User::factory()->create();
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => $user->id,
        'current_step_no' => 0,
        'next_step_at' => now()->subMinute(),
    ]);

    $dispatched = app(AutomationRunner::class)->runDue();

    $state->refresh();

    expect($dispatched)->toBe(1)
        ->and(fakeTelegram()->sentTo($user->tg_chat_id))->toHaveCount(1)
        ->and(fakeTelegram()->lastSentTo($user->tg_chat_id)['params']['text'])->toBe('Step 0 for '.$user->first_name)
        ->and($state->current_step_no)->toBe(1)
        // Decision 4: the 48h delay counts from the step just sent.
        ->and($state->next_step_at->toDateTimeString())->toBe('2026-08-19 10:00:00')
        ->and($automation->steps->firstWhere('step_no', 0)->refresh()->sent_count)->toBe(1);
});

it('proves the claim is atomic: concurrent ticks cannot double-dispatch a step', function () {
    Queue::fake();
    $automation = dripAutomation([1]);
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => User::factory()->create()->id,
        'current_step_no' => 0,
        'next_step_at' => now()->subMinute(),
    ]);

    // Tick A claims: one delivery row, state parked out of the due set.
    app(AutomationRunner::class)->runDue();
    Queue::assertPushed(SendAutomationStepJob::class, 1);

    expect(AutomationStepDelivery::query()->count())->toBe(1)
        ->and($state->refresh()->next_step_at)->toBeNull();

    // Tick B (a racing scheduler) finds nothing due…
    app(AutomationRunner::class)->runDue();
    Queue::assertPushed(SendAutomationStepJob::class, 1);

    // …and even a raw replay of the claim hits the DB-level defense:
    // unique(automation_user_state_id, automation_step_id).
    expect(fn () => AutomationStepDelivery::query()->create([
        'automation_user_state_id' => $state->id,
        'automation_step_id' => $automation->steps->first()->id,
        'user_id' => $state->user_id,
        'status' => 'queued',
        'queued_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('does not advance state before the message is safely processed', function () {
    Queue::fake(); // the dispatched job is "lost" — worker never runs it
    $automation = dripAutomation([1, 48]);
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => User::factory()->create()->id,
        'current_step_no' => 0,
        'next_step_at' => now()->subMinute(),
    ]);

    app(AutomationRunner::class)->runDue();

    $state->refresh();

    // Claimed and parked — but NOT advanced, and nothing sent.
    expect($state->current_step_no)->toBe(0)
        ->and($state->next_step_at)->toBeNull()
        ->and(fakeTelegram()->nothingSent())->toBeTrue()
        ->and(AutomationStepDelivery::query()->value('status'))->toBe(AutomationDeliveryStatus::Queued);
});

it('recovers a step whose job dispatch was lost — nothing is silently dropped', function () {
    config()->set('telegram.automation_delivery_stall_seconds', 0);
    $automation = dripAutomation([1, 48]);
    $user = User::factory()->create();
    // The exact crash-window state: transaction committed (delivery queued,
    // state parked) but the process died before dispatching the job.
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => $user->id,
        'current_step_no' => 0,
        'next_step_at' => null,
    ]);
    $delivery = AutomationStepDelivery::factory()->create([
        'automation_user_state_id' => $state->id,
        'automation_step_id' => $automation->steps->first()->id,
        'user_id' => $user->id,
        'status' => 'queued',
    ]);
    AutomationStepDelivery::query()->whereKey($delivery->id)->update(['updated_at' => now()->subMinutes(10)]);

    app(AutomationRunner::class)->recoverStalled();

    $state->refresh();

    expect(fakeTelegram()->sentTo($user->tg_chat_id))->toHaveCount(1)
        ->and($state->current_step_no)->toBe(1)
        ->and($delivery->refresh()->status)->toBe(AutomationDeliveryStatus::Sent);
});

it('resets and retries deliveries whose worker died mid-send', function () {
    config()->set('telegram.automation_delivery_stall_seconds', 0);
    $automation = dripAutomation([1]);
    $user = User::factory()->create();
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => $user->id,
        'current_step_no' => 0,
        'next_step_at' => null, // already claimed
    ]);
    $delivery = AutomationStepDelivery::factory()->create([
        'automation_user_state_id' => $state->id,
        'automation_step_id' => $automation->steps->first()->id,
        'user_id' => $user->id,
        'status' => 'sending', // worker died holding it
    ]);
    AutomationStepDelivery::query()->whereKey($delivery->id)->update(['updated_at' => now()->subHour()]);

    app(AutomationRunner::class)->recoverStalled();

    expect(fakeTelegram()->sentTo($user->tg_chat_id))->toHaveCount(1)
        ->and(AutomationStepDelivery::query()->value('status'))->toBe(AutomationDeliveryStatus::Sent);
});

it('lets only one worker process a delivery', function () {
    $automation = dripAutomation([1]);
    $user = User::factory()->create();
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => $user->id,
        'next_step_at' => null,
    ]);
    $delivery = AutomationStepDelivery::factory()->create([
        'automation_user_state_id' => $state->id,
        'automation_step_id' => $automation->steps->first()->id,
        'user_id' => $user->id,
        'status' => 'sending', // another worker owns it RIGHT NOW
        'updated_at' => now(),
    ]);

    (new SendAutomationStepJob($delivery->id))->handle(
        app(BotLocaleResolver::class),
        app(TokenRenderer::class),
        app(EmbeddedButtonsRenderer::class),
        app(BotMessageSender::class),
        app(AutomationStateAdvancer::class),
    );

    // The queued→sending claim matched zero rows: no duplicate send.
    expect(fakeTelegram()->nothingSent())->toBeTrue();
});

it('completes the journey and applies the cooldown', function () {
    Carbon::setTestNow('2026-08-17 10:00:00');
    $automation = dripAutomation([1], cooldownDays: 30);
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => User::factory()->create()->id,
        'current_step_no' => 0,
        'next_step_at' => now()->subMinute(),
    ]);

    app(AutomationRunner::class)->runDue();

    $state->refresh();

    expect($state->status)->toBe(AutomationUserStatus::Cooldown)
        ->and($state->completed_at)->not->toBeNull()
        ->and($state->next_step_at)->toBeNull()
        ->and($state->cooldown_until->toDateTimeString())->toBe('2026-09-16 10:00:00');
});

it('sends nothing while paused and preserves next_step_at for resume', function () {
    $automation = dripAutomation([1]);
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => User::factory()->create()->id,
        'current_step_no' => 0,
        'next_step_at' => now()->subHour(),
    ]);
    $frozenAt = $state->next_step_at;

    $automation->update(['is_active' => false]);

    expect(app(AutomationRunner::class)->runDue())->toBe(0)
        ->and(fakeTelegram()->nothingSent())->toBeTrue()
        ->and($state->refresh()->next_step_at->equalTo($frozenAt))->toBeTrue();

    // Resume: the frozen enrollment continues from where it stopped (spec §4.10).
    $automation->update(['is_active' => true]);

    expect(app(AutomationRunner::class)->runDue())->toBe(1)
        ->and(fakeTelegram()->nothingSent())->toBeFalse();
});

it('re-queues the delivery when paused between claim and job execution', function () {
    config()->set('telegram.automation_delivery_stall_seconds', 0);
    $automation = dripAutomation([1]);
    $user = User::factory()->create();
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => $user->id,
        'current_step_no' => 0,
        'next_step_at' => now()->subMinute(),
    ]);

    Queue::fake();
    app(AutomationRunner::class)->runDue(); // claimed; job "in flight"
    $automation->update(['is_active' => false]); // paused before the worker ran

    $delivery = AutomationStepDelivery::query()->first();
    (new SendAutomationStepJob($delivery->id))->handle(
        app(BotLocaleResolver::class),
        app(TokenRenderer::class),
        app(EmbeddedButtonsRenderer::class),
        app(BotMessageSender::class),
        app(AutomationStateAdvancer::class),
    );

    // Paused sends nothing (spec §4.10) and NOTHING is lost: the delivery
    // waits as queued; recovery refuses to touch paused automations.
    AutomationStepDelivery::query()->whereKey($delivery->id)->update(['updated_at' => now()->subMinutes(10)]);

    expect(fakeTelegram()->nothingSent())->toBeTrue()
        ->and($delivery->refresh()->status)->toBe(AutomationDeliveryStatus::Queued)
        ->and(app(AutomationRunner::class)->recoverStalled())->toBe(0);
});

it('resumes a paused-parked delivery through recovery once reactivated', function () {
    config()->set('telegram.automation_delivery_stall_seconds', 0);
    $automation = dripAutomation([1]);
    $automation->update(['is_active' => false]);
    $user = User::factory()->create();
    // Frozen mid-flight while paused: parked state + queued delivery.
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => $user->id,
        'current_step_no' => 0,
        'next_step_at' => null,
    ]);
    $delivery = AutomationStepDelivery::factory()->create([
        'automation_user_state_id' => $state->id,
        'automation_step_id' => $automation->steps->first()->id,
        'user_id' => $user->id,
        'status' => 'queued',
    ]);
    AutomationStepDelivery::query()->whereKey($delivery->id)->update(['updated_at' => now()->subMinutes(10)]);

    $automation->update(['is_active' => true]);
    app(AutomationRunner::class)->recoverStalled();

    expect(fakeTelegram()->sentTo($user->tg_chat_id))->toHaveCount(1)
        ->and($delivery->refresh()->status)->toBe(AutomationDeliveryStatus::Sent);
});

it('enrolls genuinely inactive users and only them', function () {
    $automation = Automation::factory()->inactiveTrigger(14)->create();
    AutomationStep::factory()->for($automation)->create(['step_no' => 0, 'delay_hours' => 0]);

    $active = User::factory()->create(['last_active_at' => now()->subDay()]);
    $stale = User::factory()->inactiveForDays(20)->create();
    $neverActive = User::factory()->create(['last_active_at' => null, 'joined_at' => now()->subDays(20)]);
    $blocked = User::factory()->blocked()->inactiveForDays(20)->create();

    $enrolled = app(AutomationEnroller::class)->enrollInactive();

    expect($enrolled)->toBe(2)
        ->and(AutomationUserState::query()->pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$stale->id, $neverActive->id])->sort()->values()->all());
});

it('blocks re-entry during cooldown and allows it after expiry', function () {
    $automation = Automation::factory()->inactiveTrigger(14)->create();
    AutomationStep::factory()->for($automation)->create(['step_no' => 0, 'delay_hours' => 0]);
    $user = User::factory()->inactiveForDays(30)->create();

    AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => $user->id,
        'status' => AutomationUserStatus::Cooldown,
        'next_step_at' => null,
        'completed_at' => now()->subDays(5),
        'cooldown_until' => now()->addDays(25),
        'trigger_key' => 'inactive:'.now()->subDays(5)->toDateString(),
    ]);

    expect(app(AutomationEnroller::class)->enrollInactive())->toBe(0);

    // Cooldown expired → a fresh enrollment (new trigger_key) is allowed.
    AutomationUserState::query()->update(['cooldown_until' => now()->subDay()]);

    expect(app(AutomationEnroller::class)->enrollInactive())->toBe(1)
        ->and(AutomationUserState::query()->count())->toBe(2);
});

it('never re-enrolls a user with an active state', function () {
    $automation = Automation::factory()->inactiveTrigger(14)->create();
    AutomationStep::factory()->for($automation)->create(['step_no' => 0, 'delay_hours' => 0]);
    $user = User::factory()->inactiveForDays(30)->create();

    AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => $user->id,
        'status' => AutomationUserStatus::Active,
    ]);

    expect(app(AutomationEnroller::class)->enrollInactive())->toBe(0);
});

it('sends steps in English to everyone and renders url buttons', function () {
    $automation = dripAutomation([1]);
    $step = $automation->steps->first();
    $step->update(['buttons' => [[
        'kind' => 'url',
        'url' => 'https://example.test',
        'label' => ['en' => 'Play now', 'am' => 'አሁን ይጫወቱ'],
    ]]]);
    AutomationStepTranslation::factory()->amharic()->create([
        'automation_step_id' => $step->id,
        'text' => 'ደረጃ ለ{first_name}',
    ]);

    $amUser = User::factory()->amharic()->create();
    $state = AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => $amUser->id,
        'next_step_at' => now()->subMinute(),
    ]);

    app(AutomationRunner::class)->runDue();

    $sent = fakeTelegram()->lastSentTo($amUser->tg_chat_id);

    expect($sent['params']['text'])->not->toContain('ደረጃ')->toContain($amUser->first_name)
        ->and($sent['params']['reply_markup']['inline_keyboard'][0][0]['text'])->toBe('Play now');
});

it('skips blocked users without counting the step', function () {
    $automation = dripAutomation([1]);
    $user = User::factory()->blocked()->create();
    AutomationUserState::factory()->create([
        'automation_id' => $automation->id,
        'user_id' => $user->id,
        'next_step_at' => now()->subMinute(),
    ]);

    app(AutomationRunner::class)->runDue();

    expect(fakeTelegram()->nothingSent())->toBeTrue()
        ->and($automation->steps->first()->refresh()->sent_count)->toBe(0);
});
