<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Tables\Table;

/** Everyone who talks to the bot (spec §5.7). The bot creates them, never an admin. */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    // Also switches the global search box on; WorkspaceSearch does the searching.
    protected static ?string $recordTitleAttribute = 'first_name';

    protected static ?string $modelLabel = 'person';

    protected static ?string $pluralModelLabel = 'people';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'view' => ViewUser::route('/{record}'),
        ];
    }
}
