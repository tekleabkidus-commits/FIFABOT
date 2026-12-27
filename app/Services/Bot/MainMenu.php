<?php

declare(strict_types=1);

namespace App\Services\Bot;

use App\Services\SettingsService;

/** The four fixed buttons of the bot's menu: names, links and on/off. */
final class MainMenu
{
    /** Button key => default label. */
    public const BUTTONS = ['sport' => '⚽ Sport', 'casino' => '🎰 Casino', 'referral' => '🎁 Referral', 'support' => '💬 Support'];

    /** Buttons that can open a website. */
    public const LINKED = ['sport', 'casino', 'support'];

    public function __construct(private readonly SettingsService $settings) {}

    public function isOn(string $button): bool
    {
        return (bool) $this->settings->get("rewards.menu_{$button}_enabled", true);
    }

    public function label(string $button): string
    {
        return (string) $this->settings->get("rewards.menu_{$button}_label", self::BUTTONS[$button]);
    }

    /** @return array<string, bool|string|null> flat form state */
    public function state(): array
    {
        $state = ['extra' => (bool) $this->settings->get('rewards.extra_menu_enabled', false)];

        foreach (array_keys(self::BUTTONS) as $button) {
            $state[$button.'_on'] = $this->isOn($button);
            $state[$button.'_label'] = $this->label($button);
        }

        foreach (self::LINKED as $button) {
            $state[$button.'_url'] = $this->settings->get("rewards.{$button}_url") ?: null;
        }

        return $state;
    }

    /**
     * @param  array<string, bool|string|null>  $state
     * @return array<string, array{from: mixed, to: mixed}> what changed
     */
    public function update(array $state): array
    {
        $values = ['rewards.extra_menu_enabled' => (bool) ($state['extra'] ?? false)];

        foreach (array_keys(self::BUTTONS) as $button) {
            $values["rewards.menu_{$button}_enabled"] = (bool) ($state[$button.'_on'] ?? false);
            $values["rewards.menu_{$button}_label"] = trim((string) $state[$button.'_label']);
        }

        foreach (self::LINKED as $button) {
            $values["rewards.{$button}_url"] = trim((string) ($state[$button.'_url'] ?? '')) ?: null;
        }

        return $this->settings->update($values);
    }
}
