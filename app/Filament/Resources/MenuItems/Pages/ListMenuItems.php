<?php

declare(strict_types=1);

namespace App\Filament\Resources\MenuItems\Pages;

use App\Enums\BotLanguage;
use App\Filament\Resources\MenuItems\MenuItemResource;
use App\Services\AuditLogger;
use App\Services\Bot\BotMessageService;
use App\Services\Bot\MainMenu;
use App\Services\Bot\MenuRenderer;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;

class ListMenuItems extends ListRecords
{
    protected static string $resource = MenuItemResource::class;

    protected string $view = 'filament.resources.menu-items.pages.list-menu-items';

    public function getTitle(): string
    {
        return 'Menu buttons';
    }

    public function getSubheading(): string
    {
        return 'The buttons people see under every bot message.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add button')];
    }

    public function mainButtonsAction(): Action
    {
        return Action::make('mainButtons')
            ->label('Edit main buttons')
            ->color('gray')
            ->visible(fn (): bool => auth()->user()->isOwner())
            ->slideOver()
            ->modalSubmitActionLabel('Save')
            ->fillForm(fn (): array => app(MainMenu::class)->state())
            ->schema([
                ...array_map($this->buttonFields(...), array_keys(MainMenu::BUTTONS)),
                Toggle::make('extra')->label('Also show the extra buttons below these'),
            ])
            ->action(function (array $data): void {
                abort_unless(auth()->user()->isOwner(), 403);
                $changes = app(MainMenu::class)->update($data);

                if ($changes !== []) {
                    app(AuditLogger::class)->log('bot.menu.updated', null, ['changed' => $changes]);
                }

                Notification::make()->title('Menu saved')->success()->send();
            });
    }

    private function buttonFields(string $button): Grid
    {
        $fields = [
            Toggle::make($button.'_on')->label('Show “'.ucfirst($button).'”')->columnSpanFull(),
            TextInput::make($button.'_label')->label('Name')->maxLength(40)->required(),
        ];

        if (in_array($button, MainMenu::LINKED, true)) {
            $fields[] = TextInput::make($button.'_url')->label('Opens')->url()->startsWith('https://')->maxLength(2048)
                ->placeholder($button === 'support' ? 'Empty = chat in your inbox' : 'https://');
        }

        return Grid::make(2)->schema($fields);
    }

    protected function getViewData(): array
    {
        $menu = app(MainMenu::class);

        return [
            'menu' => $menu,
            'keyboard' => app(MenuRenderer::class)->rootKeyboard(BotLanguage::En)['inline_keyboard'] ?? [],
            'welcome' => strtr(app(BotMessageService::class)->content('welcome')['text'], ['{first_name}' => 'Abel', '{referral_link}' => 'https://t.me/…']),
            'extraOn' => $menu->state()['extra'],
        ];
    }
}
