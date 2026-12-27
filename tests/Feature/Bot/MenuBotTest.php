<?php

declare(strict_types=1);

use App\Models\MenuItem;
use App\Models\MenuItemTranslation;
use App\Services\SettingsService;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
});

function menuItem(array $attrs = [], string $label = 'Item', ?string $replyText = null): MenuItem
{
    $item = MenuItem::factory()->create($attrs);
    MenuItemTranslation::factory()->for($item)->create([
        'label' => $label,
        'reply_text' => $replyText,
    ]);

    return $item;
}

it('sends the translated reply for a reply action', function () {
    $item = menuItem(label: 'About us', replyText: 'FIFA Bot — Ethiopia’s home of sport.');

    postWebhook(telegramCallbackUpdate(6001, "menu:{$item->id}"));

    expect(fakeTelegram()->lastSentTo(6001)['params']['text'])
        ->toBe('FIFA Bot — Ethiopia’s home of sport.')
        ->and(fakeTelegram()->callsTo('answerCallbackQuery'))->toHaveCount(1);
});

it('renders submenu children with a back button', function () {
    $parent = menuItem(['action_type' => 'submenu'], label: 'Games');
    $child = MenuItem::factory()->for($parent, 'parent')->url('https://example.test/games')->create();
    MenuItemTranslation::factory()->for($child)->create(['label' => 'All games']);

    postWebhook(telegramCallbackUpdate(6001, "menu:{$parent->id}"));

    $rows = fakeTelegram()->lastSentTo(6001)['params']['reply_markup']['inline_keyboard'];

    expect($rows[0][0])->toMatchArray(['text' => 'All games', 'url' => 'https://example.test/games'])
        ->and(end($rows)[0]['text'])->toContain('Back')
        ->and(end($rows)[0]['callback_data'])->toBe('menu:0');
});

it('returns to the main menu via menu:0', function () {
    menuItem(label: 'Root A');

    postWebhook(telegramCallbackUpdate(6001, 'menu:0'));

    $sent = fakeTelegram()->lastSentTo(6001);

    expect($sent['params']['text'])->toContain('Choose')
        ->and($sent['params']['reply_markup']['inline_keyboard'][0][0]['text'])->toContain('Sport');
});

it('renders url and webapp items as link buttons, not callbacks', function () {
    menuItem(['action_type' => 'url', 'url' => 'https://example.test', 'position' => 0], label: 'Website');
    menuItem(['action_type' => 'webapp', 'url' => 'https://example.test/app', 'position' => 1], label: 'Mini App');

    postWebhook(telegramCallbackUpdate(6001, 'menu:0'));

    $rows = fakeTelegram()->lastSentTo(6001)['params']['reply_markup']['inline_keyboard'];

    expect($rows[0][0]['text'])->toContain('Sport')
        ->and($rows[0][1]['text'])->toContain('Casino');
});

it('hides inactive items from keyboards', function () {
    menuItem(['position' => 0], label: 'Visible');
    menuItem(['position' => 1, 'is_active' => false], label: 'Hidden');

    postWebhook(telegramCallbackUpdate(6001, 'menu:0'));

    $rows = fakeTelegram()->lastSentTo(6001)['params']['reply_markup']['inline_keyboard'];

    // Rewards are on by default, so the referral button is always there.
    expect($rows)->toHaveCount(2)
        ->and($rows[1][0]['text'])->toContain('Referral');

    app(SettingsService::class)->set('rewards.extra_menu_enabled', true);
    postWebhook(telegramCallbackUpdate(6001, 'menu:0'));
    $labels = json_encode(fakeTelegram()->lastSentTo(6001)['params']['reply_markup']);

    expect($labels)->toContain('Visible')->not->toContain('Hidden');
});

it('answers gracefully when a tapped item is inactive or gone', function () {
    $item = menuItem(['is_active' => false], label: 'Old');

    postWebhook(telegramCallbackUpdate(6001, "menu:{$item->id}"));

    $answer = fakeTelegram()->callsTo('answerCallbackQuery')[0];

    expect($answer['params']['text'])->toContain('no longer available')
        ->and(fakeTelegram()->nothingSent())->toBeTrue();
});

it('always answers hostile callback payloads', function () {
    postWebhook(telegramCallbackUpdate(6001, 'menu:999999; DROP TABLE users'));

    expect(fakeTelegram()->callsTo('answerCallbackQuery'))->toHaveCount(1)
        ->and(fakeTelegram()->nothingSent())->toBeTrue();
});

it('detects circular parenting', function () {
    $a = MenuItem::factory()->submenu()->create();
    $b = MenuItem::factory()->submenu()->for($a, 'parent')->create();
    $c = MenuItem::factory()->submenu()->for($b, 'parent')->create();

    expect($a->wouldCreateCycle($c->id))->toBeTrue()
        ->and($a->wouldCreateCycle($a->id))->toBeTrue()
        ->and($c->wouldCreateCycle($a->id))->toBeFalse()
        ->and($a->wouldCreateCycle(null))->toBeFalse();
});
