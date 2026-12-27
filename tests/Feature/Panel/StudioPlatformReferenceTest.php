<?php

declare(strict_types=1);

use App\Filament\Pages\Reports;
use App\Filament\Resources\Broadcasts\Schemas\BroadcastWizard;
use App\Models\Admin;
use App\Models\Automation;
use App\Models\Broadcast;
use App\Models\User;
use Livewire\Livewire;

it('builds a campaign in three steps', function () {
    expect(BroadcastWizard::steps())->toHaveCount(3);
});

it('lists real campaigns', function () {
    Broadcast::factory()->create(['name' => 'Example draft campaign']);

    $this->actingAs(Admin::factory()->owner()->create())->get('/admin/broadcasts')
        ->assertOk()
        ->assertSee('Example draft campaign')
        ->assertSee('New campaign');
});

it('lists people and opens the chosen person', function () {
    User::factory()->create(['first_name' => 'Example A']);
    $second = User::factory()->create(['first_name' => 'Example B']);

    $this->actingAs(Admin::factory()->owner()->create())->get('/admin/users')
        ->assertOk()
        ->assertSee('Example A')
        ->assertSee('Example B');

    $this->get('/admin/users/'.$second->id)->assertOk()->assertSee('Example B')->assertDontSee('Example A');
});

it('lists real automations', function () {
    Automation::factory()->create(['name' => 'Real welcome journey']);

    $this->actingAs(Admin::factory()->owner()->create())->get('/admin/automations')
        ->assertOk()
        ->assertSee('Real welcome journey');
});

it('shows a working report time-window selector', function () {
    Livewire::actingAs(Admin::factory()->owner()->create())->test(Reports::class)
        ->call('setPeriod', 7)
        ->assertSet('period', 7)
        ->call('setPeriod', 90)
        ->assertSet('period', 90)
        ->assertHasNoErrors();
});
