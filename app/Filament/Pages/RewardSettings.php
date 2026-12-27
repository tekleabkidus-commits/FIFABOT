<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Services\AuditLogger;
use App\Services\Rewards\RewardService;
use App\Services\SettingsService;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RewardSettings extends Page
{
    protected string $view = 'filament.pages.form';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->isOwner() === true;
    }

    public function getTitle(): string
    {
        return 'Reward setup';
    }

    public function getSubheading(): string
    {
        return 'What people earn for inviting friends, and how they take it out.';
    }

    protected function getViewData(): array
    {
        return ['canSave' => true];
    }

    public function mount(): void
    {
        $settings = app(SettingsService::class);

        $this->form->fill([
            'enabled' => (bool) $settings->get('rewards.enabled', true),
            'withdrawals_enabled' => (bool) $settings->get('rewards.withdrawals_enabled', true),
            'require_channel' => (bool) $settings->get('rewards.require_channel', true),
            'reward_etb' => $settings->get('rewards.amount_etb', 2),
            'daily_cap' => $settings->get('rewards.daily_referral_cap', RewardService::DEFAULT_DAILY_REFERRAL_CAP),
            'denominations' => (array) $settings->get('rewards.denominations', RewardService::DENOMINATIONS),
            'brand' => $settings->get('rewards.redemption_brand', 'FIFA Bot'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Earning')->columns(2)->schema([
                Toggle::make('enabled')->label('Pay people for inviting friends')->columnSpanFull()
                    ->helperText('Only friends who join after you switch this on are paid for.'),
                TextInput::make('reward_etb')->label('Reward per friend')->suffix('ETB')->numeric()->integer()->minValue(0)->maxValue(10000)->required(),
                TextInput::make('daily_cap')->label('Most paid friends per person, per day')->numeric()->integer()->minValue(0)->maxValue(10000)->required()
                    ->helperText('Stops fake sign-ups from draining rewards. The rest are paid on later days. 0 = no limit.'),
                Toggle::make('require_channel')->label('Ask people to join your channel first')->columnSpanFull()
                    ->helperText('Set the channel in Settings.'),
            ]),
            Section::make('Taking rewards out')->schema([
                Toggle::make('withdrawals_enabled')->label('Let people swap their balance for promo codes'),
                CheckboxList::make('denominations')->label('Amounts they can choose')->columns(3)
                    ->options(array_combine(RewardService::DENOMINATIONS, array_map(fn (int $etb): string => $etb.' ETB', RewardService::DENOMINATIONS))),
                TextInput::make('brand')->label('Where the code is used')->maxLength(80)->required()->helperText('Named in the message that carries the code.'),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        $settings = app(SettingsService::class);

        $values = [
            'rewards.enabled' => (bool) $data['enabled'],
            'rewards.withdrawals_enabled' => (bool) $data['withdrawals_enabled'],
            'rewards.require_channel' => (bool) $data['require_channel'],
            'rewards.amount_etb' => (int) $data['reward_etb'],
            'rewards.daily_referral_cap' => (int) $data['daily_cap'],
            'rewards.redemption_brand' => trim((string) $data['brand']),
            'rewards.denominations' => array_values(array_intersect(RewardService::DENOMINATIONS, array_map('intval', (array) $data['denominations']))),
        ];

        // Switching on starts a new programme: friends invited while it was
        // off were never promised a reward and must not be paid in bulk.
        if ($values['rewards.enabled'] && ! $settings->get('rewards.enabled', true)) {
            $values = ['rewards.eligible_since' => now()->toIso8601String(), ...$values];
        }

        $changes = $settings->update($values);

        if ($changes !== []) {
            app(AuditLogger::class)->log('rewards.settings.updated', null, ['changed' => $changes]);
        }

        Notification::make()->title('Rewards saved')->success()->send();
    }
}
