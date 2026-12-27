<?php

declare(strict_types=1);

use App\Filament\Pages\Calendar;
use App\Filament\Pages\Settings;
use App\Models\Admin;
use App\Models\Broadcast;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = Admin::factory()->owner()->create();
});

it('loads Home with live numbers and what needs a person', function () {
    User::factory()->create(['first_name' => 'Support Example', 'support_status' => 'open']);

    $this->actingAs($this->owner)
        ->get('/admin')
        ->assertOk()
        ->assertSee('1 person is waiting for a reply');

    $this->get('/admin/inbox')->assertOk()->assertSee('Support Example');
});

it('shows a genuine scheduled campaign on the monthly calendar', function () {
    $date = now(config('app.display_timezone'))->addDays(3);
    Broadcast::factory()->create([
        'name' => 'Calendar verification',
        'status' => 'scheduled',
        'scheduled_at' => $date,
    ]);

    Livewire::actingAs($this->owner)
        ->test(Calendar::class)
        ->set('monthOffset', $date->month === now(config('app.display_timezone'))->month ? 0 : 1)
        ->assertSee('Calendar verification')
        ->set('monthOffset', 0)
        ->call('nextMonth')
        ->assertSet('monthOffset', 1)
        ->call('currentMonth')
        ->assertSet('monthOffset', 0);
});

it('renders reports and delivery without inventing totals', function () {
    $this->actingAs($this->owner)
        ->get('/admin/reports')
        ->assertOk()
        ->assertSee('What your campaigns achieved');

    $this->get('/admin/delivery-center')
        ->assertOk()
        ->assertSee('Messages on their way');
});

it('lets viewers read settings but not save them', function () {
    Livewire::actingAs(Admin::factory()->viewer()->create())
        ->test(Settings::class)
        ->assertOk()
        ->assertDontSee('kb-savebar');

    Livewire::actingAs($this->owner)->test(Settings::class)->assertOk()->assertSee('kb-savebar');
});

it('ships one stylesheet with light, dark and phone layouts', function () {
    expect(file_get_contents(public_path('css/fifabot.css')))
        ->toContain('--kb-brand:')
        ->toContain('.dark {')
        ->toContain('.kb-phone-bar')
        ->toContain('.fi-ta')
        ->toContain('.fi-input-wrp');
});
