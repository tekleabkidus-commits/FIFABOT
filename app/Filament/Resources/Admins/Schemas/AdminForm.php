<?php

namespace App\Filament\Resources\Admins\Schemas;

use App\Enums\AdminRole;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class AdminForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->minLength(10)
                    ->helperText('At least 10 characters. Leave empty to keep the current one.'),
                Select::make('role')
                    ->options([
                        AdminRole::Owner->value => 'Owner: everything',
                        AdminRole::Marketer->value => 'Marketer: campaigns, bot content and chats',
                        AdminRole::Viewer->value => 'Viewer: can look, not change',
                    ])
                    ->required()
                    ->native(false),
            ]);
    }
}
