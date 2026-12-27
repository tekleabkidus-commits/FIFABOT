<?php

declare(strict_types=1);

use App\Jobs\SendBroadcastChunkJob;
use App\Models\Broadcast;
use App\Models\BroadcastTranslation;
use App\Models\User;
use App\Services\Broadcasts\AudienceSnapshot;
use App\Services\ContactPolicy;
use App\Services\SettingsService;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-06 12:00:00', 'Africa/Addis_Ababa'));
});

it('allows everyone exactly 20 promotions a day, then holds the next one', function () {
    $user = User::factory()->create()->refresh();
    $policy = app(ContactPolicy::class);

    $answers = array_map(fn (int $n): string => $policy->reserve($user, "campaign:{$n}"), range(1, 21));

    expect($user->daily_message_limit)->toBe(20)
        ->and(array_count_values($answers))->toBe(['send' => 20, 'wait' => 1])
        ->and($answers[20])->toBe('wait');

    $this->travelTo(Carbon::parse('2026-10-07 09:00:00', 'Africa/Addis_Ababa'));
    expect($policy->reserve($user, 'campaign:21'))->toBe('send');
});

it('never goes above 20 even when a larger number is stored', function () {
    app(SettingsService::class)->set('messaging.daily_limit', 500);

    expect(app(ContactPolicy::class)->dailyLimit())->toBe(20);
});

it('raises existing members and the setting to 20', function () {
    $user = User::factory()->create(['daily_message_limit' => 3]);
    app(SettingsService::class)->set('messaging.daily_limit', 3);

    (require database_path('migrations/2026_12_27_000001_raise_daily_message_limit.php'))->up();

    expect($user->refresh()->daily_message_limit)->toBe(20)
        ->and(app(ContactPolicy::class)->dailyLimit())->toBe(20);
});

it('lets members pick any number up to the limit', function (string $command, int $expected) {
    $user = User::factory()->create()->refresh();

    postWebhook(telegramMessageUpdate($user->tg_chat_id, $command))->assertOk();

    expect($user->refresh()->daily_message_limit)->toBe($expected);
})->with([
    ['/frequency 1', 1],
    ['/frequency 12', 12],
    ['/frequency 20', 20],
    ['/frequency 21', 20],
    ['/frequency 0', 20],
]);

it('sends held-over messages in the morning, not at midnight', function () {
    $user = User::factory()->create();
    $policy = app(ContactPolicy::class);
    $heldSince = now();

    $this->travelTo(Carbon::parse('2026-10-07 00:05:00', 'Africa/Addis_Ababa'));
    expect($policy->reserve($user, 'journey:1', heldSince: $heldSince))->toBe('wait')
        ->and($policy->resumeAt()->timezone('Africa/Addis_Ababa')->format('Y-m-d H:i'))->toBe('2026-10-07 08:00');

    $this->travelTo(Carbon::parse('2026-10-07 08:00:00', 'Africa/Addis_Ababa'));
    expect($policy->reserve($user, 'journey:1', heldSince: $heldSince))->toBe('send');
});

it('resumes at the end of quiet hours', function () {
    app(SettingsService::class)->set('messaging.quiet_start', 22);
    app(SettingsService::class)->set('messaging.quiet_end', 7);
    $this->travelTo(Carbon::parse('2026-10-06 23:00:00', 'Africa/Addis_Ababa'));

    expect(app(ContactPolicy::class)->resumeAt()->timezone('Africa/Addis_Ababa')->format('Y-m-d H:i'))->toBe('2026-10-07 07:00');
});

it('keeps a held campaign asleep instead of waking it every minute', function () {
    Queue::fake();
    $campaign = Broadcast::factory()->create(['status' => 'sending', 'queued' => 1]);
    BroadcastTranslation::factory()->for($campaign)->create();
    $user = User::factory()->create();
    app(AudienceSnapshot::class)->build($campaign);
    DB::table('broadcast_recipients')->where('user_id', $user->id)->update(['status' => 'ready', 'available_at' => now()->addHours(8)]);
    Broadcast::query()->whereKey($campaign->id)->update(['updated_at' => now()->subHour()]);

    $this->artisan('broadcasts:recover-stalled')->assertSuccessful();
    Queue::assertNothingPushed();

    $this->travel(9)->hours();
    $this->artisan('broadcasts:recover-stalled')->assertSuccessful();
    Queue::assertPushed(SendBroadcastChunkJob::class, 1);
});

it('gives each lane of a campaign its own place in the queue', function () {
    expect((new SendBroadcastChunkJob(7, 0))->uniqueId())->toBe('7:0')
        ->and((new SendBroadcastChunkJob(7, 1))->uniqueId())->toBe('7:1')
        ->and((new SendBroadcastChunkJob(7))->uniqueFor)->toBeGreaterThan(600);
});
