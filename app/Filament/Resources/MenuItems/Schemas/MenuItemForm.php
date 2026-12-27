<?php

namespace App\Filament\Resources\MenuItems\Schemas;

use App\Enums\BotLanguage;
use App\Enums\MenuActionType;
use App\Models\MenuItem;
use App\Services\MediaFileService;
use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class MenuItemForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)
            ->components([
                Section::make('Button')
                    ->columns(2)
                    ->schema([
                        Select::make('parent_id')
                            ->label('Show inside')
                            ->placeholder('First level')
                            ->options(fn (?MenuItem $record): array => MenuItem::query()
                                ->where('action_type', MenuActionType::Submenu)
                                ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                                ->with('translations')
                                ->get()
                                ->mapWithKeys(fn (MenuItem $item) => [
                                    $item->id => $item->translations->firstWhere('lang', BotLanguage::En)?->label ?? "Item #{$item->id}",
                                ])
                                ->all())
                            ->rule(fn (?MenuItem $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                                if ($record !== null && $value !== null && $record->wouldCreateCycle((int) $value)) {
                                    $fail('This parent would create a circular menu.');
                                }
                            })
                            ->native(false),
                        TextInput::make('position')->label('Order')
                            ->numeric()
                            ->default(0)
                            ->helperText('You can also drag rows in the list.'),
                        Select::make('action_type')
                            ->label('When tapped')
                            ->options([
                                MenuActionType::Reply->value => 'Send a reply',
                                MenuActionType::Submenu->value => 'Open more buttons',
                                MenuActionType::Url->value => 'Open a link',
                                MenuActionType::Webapp->value => 'Open the Mini App',
                                MenuActionType::Invite->value => 'Give a personal invite link',
                            ])
                            ->default(MenuActionType::Reply->value)
                            ->required()
                            ->live()
                            ->native(false),
                        TextInput::make('url')
                            ->label('Link')
                            ->url()
                            ->maxLength(2048)
                            ->visible(fn (Get $get): bool => in_array($get('action_type'), [MenuActionType::Url->value, MenuActionType::Webapp->value], true))
                            ->required(fn (Get $get): bool => in_array($get('action_type'), [MenuActionType::Url->value, MenuActionType::Webapp->value], true)),
                        Toggle::make('is_active')->label('On')
                            ->default(true)
                            ->inline(false)
                            ->rule(fn (Get $get, ?MenuItem $record): Closure => function (string $attribute, $value, Closure $fail) use ($get, $record) {
                                // Spec §5.2: a submenu needs at least one child to be activated.
                                if ($value
                                    && $get('action_type') === MenuActionType::Submenu->value
                                    && ($record === null || $record->children()->count() === 0)) {
                                    $fail('Add a button inside it first, then switch it on.');
                                }
                            }),
                    ]),
                Section::make('Words')
                    ->schema([
                        TextInput::make('label_en')
                            ->label('Button name')
                            ->required()
                            ->maxLength(64),
                        Textarea::make('reply_text_en')
                            ->label('Reply')
                            ->rows(4)
                            ->maxLength(4000)
                            ->visible(fn (Get $get): bool => $get('action_type') === MenuActionType::Reply->value)
                            ->required(fn (Get $get): bool => $get('action_type') === MenuActionType::Reply->value),
                    ]),
                Section::make('Picture')
                    ->collapsed()
                    ->visible(fn (Get $get): bool => $get('action_type') === MenuActionType::Reply->value)
                    ->schema([
                        FileUpload::make('media_upload')
                            ->label('Picture or video (optional)')
                            ->disk(config('filesystems.default'))
                            ->directory('media')
                            ->acceptedFileTypes(MediaFileService::acceptedMimeTypes())
                            ->maxSize(50 * 1024),
                    ]),
            ]);
    }
}
