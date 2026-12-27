<?php

declare(strict_types=1);

use App\Enums\MessageDirection;
use App\Filament\Pages\BotMessages;
use App\Filament\Pages\Home;
use App\Filament\Pages\Inbox;
use App\Filament\Resources\KeywordReplies\Pages\ListKeywordReplies;
use App\Filament\Resources\MenuItems\Pages\ListMenuItems;
use App\Filament\Support\InitialsAvatarProvider;
use App\Filament\Support\Workspace;
use App\Filament\Support\WorkspaceSearch;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\KeywordReply;
use App\Models\KeywordReplyTranslation;
use App\Models\TelegramMessage;
use App\Models\User;
use App\Services\Bot\BotMessageService;
use App\Services\Bot\MainMenu;
use App\Services\SettingsService;
use App\Services\WorkspaceMetrics;
use App\Services\WorkspaceTasks;
use Database\Seeders\SettingsSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    $this->owner = Admin::factory()->owner()->create();
});

/** @return array<string, list<string>> section => tab labels this admin sees */
function visibleScreens(Admin $admin): array
{
    test()->actingAs($admin)->get('/admin')->assertOk();

    return array_map(fn (array $section): array => array_column($section['tabs'], 'label'), Workspace::sections());
}

it('fits the whole panel into eight sections for an owner', function () {
    expect(array_keys(visibleScreens($this->owner)))
        ->toBe(['home', 'inbox', 'campaigns', 'people', 'bot', 'rewards', 'reports', 'settings']);
});

it('shows each role only the screens it can open', function (string $role) {
    $admin = Admin::factory()->{$role}()->create();
    visibleScreens($admin);

    foreach (Workspace::sections() as $section) {
        foreach ($section['tabs'] as $tab) {
            $this->get($tab['url'])->assertOk();
        }
    }

    $screens = visibleScreens($admin);
    expect($screens['settings'])->not->toContain('Team')->not->toContain('Activity log')
        ->and($screens['rewards'] ?? [])->not->toContain('Setup');
})->with(['marketer', 'viewer']);

it('marks the open section and tab', function () {
    $this->actingAs($this->owner)->get('/admin/automations')->assertOk()
        ->assertSeeInOrder(['aria-current="page"', 'Automations'], false);
});

it('loads its styles, fonts and avatars from this server only', function () {
    $html = $this->actingAs($this->owner)->get('/admin')->getContent();
    preg_match_all('/(?:src|href)="(https?:\/\/[^"]+)"/', $html, $links);
    $hosts = array_unique(array_filter(array_map(fn (string $url): ?string => parse_url($url, PHP_URL_HOST), $links[1])));

    expect(array_values($hosts))->toBe([parse_url(url('/'), PHP_URL_HOST)])
        ->and((new InitialsAvatarProvider)->get($this->owner))->toStartWith('data:image/svg+xml');
});

it('lists on Home only what needs a person', function () {
    config(['telegram.bot_token' => 'test-token']);
    app(SettingsService::class)->set('channel.id', -100123);
    app(SettingsService::class)->set('rewards.enabled', false);
    $this->actingAs($this->owner);

    Livewire::test(Home::class)->assertSee('All caught up');

    User::factory()->create(['support_status' => 'open']);
    app(WorkspaceMetrics::class)->forgetOpenConversations();
    $titles = array_column(app(WorkspaceTasks::class)->for($this->owner), 'title');

    expect($titles)->toBe(['1 person is waiting for a reply']);
});

it('reminds the owner to add a channel, but not a marketer', function () {
    config(['telegram.bot_token' => 'test-token']);
    app(SettingsService::class)->set('channel.id', null);
    app(SettingsService::class)->set('rewards.require_channel', true);
    $marketer = Admin::factory()->marketer()->create();

    expect(array_column(app(WorkspaceTasks::class)->for($this->owner), 'title'))->toContain('Add your Telegram channel')
        ->and(app(WorkspaceTasks::class)->for($marketer))->toBe([]);
});

it('measures answered chats by who wrote last', function () {
    [$answered, $waiting] = User::factory()->count(2)->create();
    foreach ([$answered, $waiting] as $user) {
        TelegramMessage::factory()->create(['user_id' => $user->id, 'direction' => MessageDirection::Inbound, 'sent_at' => now()->subHour()]);
    }
    TelegramMessage::factory()->create(['user_id' => $answered->id, 'direction' => MessageDirection::AdminOutbound, 'sent_at' => now()]);

    expect(app(WorkspaceMetrics::class)->replyRate())->toBe(50);
});

it('finds screens, people and campaigns from one search box', function () {
    $this->actingAs($this->owner);
    User::factory()->create(['first_name' => 'Meseret', 'username' => 'meseret', 'tg_chat_id' => 555000111]);
    Broadcast::factory()->create(['name' => 'Meskel offer']);
    $search = new WorkspaceSearch;

    $found = $search->getResults('mes')->getCategories();
    expect($found['People'][0]->title)->toBe('Meseret')
        ->and($found['Campaigns'][0]->title)->toBe('Meskel offer')
        ->and($found['Go to'][0]->title)->toBe('Bot › Messages')
        ->and($search->getResults('555000111')->getCategories()['People'][0]->title)->toBe('Meseret')
        ->and($search->getResults('100%')->getCategories())->toHaveCount(0);
});

it('opens the inbox on chats that need an answer', function () {
    User::factory()->create(['first_name' => 'Waiting', 'support_status' => 'open']);
    User::factory()->create(['first_name' => 'Finished', 'support_status' => 'closed']);

    Livewire::actingAs($this->owner)->test(Inbox::class)
        ->assertSee('Waiting')->assertDontSee('Finished');
});

it('lets the owner rename and hide the main bot buttons, and records it', function () {
    $menu = app(MainMenu::class);

    Livewire::actingAs($this->owner)->test(ListMenuItems::class)
        ->callAction('mainButtons', [...$menu->state(), 'casino_on' => false, 'sport_label' => '⚽ Matches'])
        ->assertHasNoActionErrors();

    expect($menu->isOn('casino'))->toBeFalse()->and($menu->label('sport'))->toBe('⚽ Matches')
        ->and(array_keys(AuditLog::query()->where('action', 'bot.menu.updated')->firstOrFail()->meta['changed']))
        ->toEqualCanonicalizing(['rewards.menu_casino_enabled', 'rewards.menu_sport_label']);
});

it('refuses a main button link that is not https', function () {
    Livewire::actingAs($this->owner)->test(ListMenuItems::class)
        ->callAction('mainButtons', [...app(MainMenu::class)->state(), 'sport_url' => 'http://example.test'])
        ->assertHasActionErrors(['sport_url']);
});

it('hides the main buttons editor from marketers', function () {
    Livewire::actingAs(Admin::factory()->marketer()->create())->test(ListMenuItems::class)
        ->assertActionHidden('mainButtons');
});

it('lets a marketer change the welcome and nothing else the bot says', function () {
    $marketer = Admin::factory()->marketer()->create();

    Livewire::actingAs($marketer)->test(BotMessages::class)
        ->fillForm(['text' => 'Selam {first_name}!'])->call('save')->assertHasNoErrors()
        ->call('selectMessage', 'withdrawal_issued')->assertForbidden();

    expect(app(BotMessageService::class)->content('welcome')['text'])->toBe('Selam {first_name}!');

    // Naming another message directly does not get around it.
    Livewire::actingAs($marketer)->test(BotMessages::class)
        ->set('selectedKey', 'withdrawal_issued')->call('save')->assertForbidden();
});

it('records switching an auto reply off', function () {
    $reply = KeywordReply::factory()->create(['is_active' => true]);
    KeywordReplyTranslation::factory()->for($reply)->create();

    Livewire::actingAs($this->owner)->test(ListKeywordReplies::class)
        ->call('updateTableColumnState', 'is_active', (string) $reply->id, false);

    expect($reply->refresh()->is_active)->toBeFalse()
        ->and(AuditLog::query()->where('subject_id', $reply->id)->where('action', 'like', '%updated%')->exists())->toBeTrue();
});

it('shows a clear page when something is missing', function () {
    $this->actingAs($this->owner)->get('/admin/nothing-here')->assertNotFound()->assertSee('We cannot find that page');
});
