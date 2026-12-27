<?php

declare(strict_types=1);

use App\Enums\MessageDirection;
use App\Filament\Pages\Inbox;
use App\Models\Admin;
use App\Models\TelegramMessage;
use App\Models\User;
use Livewire\Livewire;

it('shows the chat and the person beside it', function () {
    $admin = Admin::factory()->owner()->create();
    $user = User::factory()->create(['first_name' => 'Reference User', 'support_status' => 'open', 'support_note' => 'Follow up']);
    TelegramMessage::factory()->create(['user_id' => $user->id, 'direction' => MessageDirection::Inbound, 'text' => 'Please help with a deposit']);

    Livewire::actingAs($admin)->test(Inbox::class)
        ->call('selectConversation', $user->id)
        ->assertSee('Reference User')
        ->assertSee('Please help with a deposit')
        ->assertSee('Follow up');
});

it('opens and closes the person details', function () {
    $admin = Admin::factory()->owner()->create();
    $user = User::factory()->create(['support_status' => 'open']);

    Livewire::actingAs($admin)->test(Inbox::class)
        ->call('selectConversation', $user->id)
        ->call('toggleDetails')
        ->assertSet('showDetails', true)
        ->call('toggleDetails')
        ->assertSet('showDetails', false);
});

it('supports private notes with authorization and an audit event', function () {
    $admin = Admin::factory()->owner()->create();
    $person = User::factory()->create(['support_status' => 'open']);

    Livewire::actingAs($admin)->test(Inbox::class)
        ->call('selectConversation', $person->id)
        ->call('startNote')
        ->set('noteDraft', 'Please follow up in the morning')
        ->call('saveNote')
        ->assertHasNoErrors();

    expect($person->fresh()->support_note)->toBe('Please follow up in the morning');
    $this->assertDatabaseHas('audit_logs', ['admin_id' => $admin->id]);
});

it('does not let a viewer edit support notes or send chat replies', function () {
    $person = User::factory()->create(['support_status' => 'open']);

    Livewire::actingAs(Admin::factory()->viewer()->create())->test(Inbox::class)
        ->call('selectConversation', $person->id)
        ->assertDontSee('wire:click="startNote"', false)
        ->assertDontSee('wire:submit="submitReply"', false);
});

it('keeps the earlier stylesheets in the project but no longer loads them', function () {
    expect(file_exists(public_path('css/studio-reference.css')))->toBeTrue();

    $this->actingAs(Admin::factory()->owner()->create())->get('/admin/inbox')
        ->assertOk()
        ->assertSee('css/fifabot.css')
        ->assertDontSee('studio-reference.css');
});
