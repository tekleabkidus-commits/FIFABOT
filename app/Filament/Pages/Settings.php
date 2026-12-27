<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Policies\SettingPolicy;
use App\Services\AuditLogger;
use App\Services\ContactPolicy;
use App\Services\SettingsService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * DB-backed runtime settings (spec §5.9). Secrets never appear here — the
 * bot token/webhook secret live in env only; the page shows a connection
 * status line instead (spec §4.7). Marketers may edit content settings;
 * infrastructure keys are Owner-only, enforced server-side in save().
 */
class Settings extends Page
{
    protected string $view = 'filament.pages.form';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $settings = app(SettingsService::class);
        $features = (array) $settings->get('features', []);

        $this->form->fill([
            'daily_limit' => $settings->get('messaging.daily_limit', ContactPolicy::MAX_DAILY_LIMIT),
            'quiet_start' => $settings->get('messaging.quiet_start'),
            'quiet_end' => $settings->get('messaging.quiet_end'),
            'approval_threshold' => $settings->get('campaigns.approval_threshold', 1000),
            'channel_id' => $settings->get('channel.id'),
            'channel_url' => $settings->get('channel.url'),
            'send_rate' => $settings->get('telegram.send_rate', (int) config('telegram.send_rate')),
            'test_recipients' => array_map('strval', (array) $settings->get('broadcast.test_recipient_chat_ids', [])),
            'webapp_url' => $settings->get('webapp.url'),
            'feature_referrals' => (bool) ($features['referrals'] ?? true),
            'feature_polls' => (bool) ($features['polls'] ?? true),
            'feature_mini_app' => (bool) ($features['mini_app'] ?? true),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $locked = ! auth()->user()->isOwner();
        $hours = array_combine(range(0, 23), array_map(fn (int $hour): string => sprintf('%02d:00', $hour), range(0, 23)));

        return $schema->statePath('data')->disabled($locked)->components([
            Section::make('Messages')->description('Campaigns and automations share these limits. Replies to people who write to you are never limited.')->columns(2)->schema([
                TextInput::make('daily_limit')->label('Most promotions per person, per day')->numeric()->integer()->minValue(1)->maxValue(ContactPolicy::MAX_DAILY_LIMIT)->required()->columnSpanFull(),
                Select::make('quiet_start')->label('Quiet from')->options($hours)->placeholder('No quiet hours')->requiredWith('quiet_end')->native(false),
                Select::make('quiet_end')->label('Quiet until')->options($hours)->placeholder('No quiet hours')->requiredWith('quiet_start')->native(false)->helperText('Addis time. Waiting messages go out when quiet hours end.'),
                TextInput::make('approval_threshold')->label('Ask an Owner before sending to this many people')->numeric()->integer()->minValue(1)->required()->columnSpanFull(),
            ]),
            Section::make('Telegram channel')->description('New people are asked to join it before using the bot. Leave the ID empty to skip that step.')->columns(2)->schema([
                TextInput::make('channel_id')->label('Channel ID')->placeholder('-100…')->helperText('The bot must be an admin of the channel.'),
                TextInput::make('channel_url')->label('Channel link')->url()->placeholder('https://t.me/…'),
            ]),
            Section::make('Features')->schema([
                Toggle::make('feature_referrals')->label('Invite friends'),
                Toggle::make('feature_polls')->label('Polls'),
                Toggle::make('feature_mini_app')->label('Mini App button'),
            ]),
            Section::make('Advanced')->collapsible()->collapsed()->columns(2)->schema([
                TextInput::make('send_rate')->label('Messages per second')->numeric()->integer()->minValue(1)->maxValue((int) config('telegram.send_rate'))->required()
                    ->helperText('Up to '.(int) config('telegram.send_rate').', set on the server.'),
                TextInput::make('webapp_url')->label('Mini App link')->url(),
                TagsInput::make('test_recipients')->label('Who gets test messages')->placeholder('Telegram ID')->columnSpanFull(),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('update', Setting::class), 403);

        $state = $this->form->getState();
        $settings = app(SettingsService::class);
        $policy = new SettingPolicy;
        $admin = auth()->user();

        // Disabled fields never dehydrate (marketers don't submit owner-only
        // keys), so absent state falls back to the stored value = "no change".
        $features = (array) $settings->get('features', []);

        $values = [
            'messaging.daily_limit' => (int) ($state['daily_limit'] ?? $settings->get('messaging.daily_limit', ContactPolicy::MAX_DAILY_LIMIT)),
            'messaging.quiet_start' => array_key_exists('quiet_start', $state) ? (filled($state['quiet_start']) ? (int) $state['quiet_start'] : null) : $settings->get('messaging.quiet_start'),
            'messaging.quiet_end' => array_key_exists('quiet_end', $state) ? (filled($state['quiet_end']) ? (int) $state['quiet_end'] : null) : $settings->get('messaging.quiet_end'),
            'campaigns.approval_threshold' => (int) ($state['approval_threshold'] ?? $settings->get('campaigns.approval_threshold', 1000)),
            'channel.id' => array_key_exists('channel_id', $state)
                ? (filled($state['channel_id']) ? $state['channel_id'] : null)
                : $settings->get('channel.id'),
            'channel.url' => $state['channel_url'] ?? $settings->get('channel.url'),
            'bot.default_language' => 'en',
            'telegram.send_rate' => (int) ($state['send_rate'] ?? $settings->get('telegram.send_rate', (int) config('telegram.send_rate'))),
            'broadcast.test_recipient_chat_ids' => array_key_exists('test_recipients', $state)
                ? array_values(array_filter(array_map('intval', (array) $state['test_recipients'])))
                : (array) $settings->get('broadcast.test_recipient_chat_ids', []),
            'webapp.url' => $state['webapp_url'] ?? $settings->get('webapp.url'),
            'features' => [
                'referrals' => (bool) ($state['feature_referrals'] ?? $features['referrals'] ?? true),
                'polls' => (bool) ($state['feature_polls'] ?? $features['polls'] ?? true),
                'mini_app' => (bool) ($state['feature_mini_app'] ?? $features['mini_app'] ?? true),
            ],
        ];

        // Secrets never live in settings (spec §4.7), so old→new values are safe to audit.
        $changes = $settings->update(array_filter(
            $values,
            fn (string $key): bool => $policy->updateKey($admin, $key),
            ARRAY_FILTER_USE_KEY,
        ));

        if ($changes !== []) {
            app(AuditLogger::class)->log('settings.updated', null, ['changed' => $changes]);
        }

        Notification::make()->title('Settings saved')->success()->send();
    }

    protected function getViewData(): array
    {
        return ['canSave' => auth()->user()->isOwner()];
    }

    public function getSubheading(): string
    {
        return filled(config('telegram.bot_token')) ? 'Telegram Bot: Connected ✓' : 'Telegram Bot: not connected. Add TELEGRAM_BOT_TOKEN on the server.';
    }

    public function getTitle(): string
    {
        return 'Settings';
    }
}
