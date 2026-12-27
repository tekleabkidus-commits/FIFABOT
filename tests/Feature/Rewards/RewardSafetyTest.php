<?php

declare(strict_types=1);

use App\Filament\Pages\RewardSettings;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Rewards\RewardService;
use App\Services\SettingsService;
use Database\Seeders\SettingsSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    app(SettingsService::class)->set('channel.id', -1001234567890);
    $this->owner = Admin::factory()->owner()->create();
});

it('pays one member for at most the daily number of friends', function () {
    app(SettingsService::class)->set('rewards.enabled', true);
    app(SettingsService::class)->set('rewards.eligible_since', now()->subDay()->toIso8601String());
    app(SettingsService::class)->set('rewards.daily_referral_cap', 2);
    $this->travelTo(now('Africa/Addis_Ababa')->setTime(12, 0));

    $inviter = User::factory()->inChannel()->create();
    $friends = User::factory()->inChannel()->count(3)->create(['referred_by_user_id' => $inviter->id]);
    $rewards = app(RewardService::class);

    expect($friends->map(fn (User $friend): bool => $rewards->qualify($friend))->all())->toBe([true, true, false]);

    // Nothing is lost: the third friend counts on the next day.
    $this->travel(1)->day();
    $friends[2]->update(['channel_checked_at' => now()]);
    expect($rewards->qualify($friends[2]->refresh()))->toBeTrue();
});

it('does not pay for friends invited while rewards were off', function () {
    app(SettingsService::class)->set('rewards.enabled', false);
    app(SettingsService::class)->set('rewards.eligible_since', now()->subYear()->toIso8601String());
    $inviter = User::factory()->inChannel()->create();
    $before = User::factory()->inChannel()->create(['referred_by_user_id' => $inviter->id]);

    $this->travel(1)->hours();
    Livewire::actingAs($this->owner)->test(RewardSettings::class)
        ->fillForm(['enabled' => true])->call('save')->assertHasNoFormErrors();
    $this->travel(1)->minutes();

    $after = User::factory()->inChannel()->create(['referred_by_user_id' => $inviter->id]);
    $before->update(['channel_checked_at' => now()]);

    expect(app(RewardService::class)->qualify($before->refresh()))->toBeFalse()
        ->and(app(RewardService::class)->qualify($after))->toBeTrue();
});

it('records what changed in the reward setup, from and to', function () {
    Livewire::actingAs($this->owner)->test(RewardSettings::class)
        ->fillForm(['reward_etb' => 7])->call('save')->assertHasNoFormErrors();

    $change = AuditLog::query()->where('action', 'rewards.settings.updated')->firstOrFail()->meta['changed']['rewards.amount_etb'];

    expect($change['to'])->toBe(7)->and($change)->toHaveKey('from');
});

it('keeps reward setup away from marketers and viewers', function (string $role) {
    $this->actingAs(Admin::factory()->{$role}()->create())->get('/admin/reward-settings')->assertForbidden();
})->with(['marketer', 'viewer']);
