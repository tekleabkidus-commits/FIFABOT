<?php

namespace App\Filament\Resources\KeywordReplies;

use App\Filament\Resources\KeywordReplies\Pages\CreateKeywordReply;
use App\Filament\Resources\KeywordReplies\Pages\EditKeywordReply;
use App\Filament\Resources\KeywordReplies\Pages\ListKeywordReplies;
use App\Filament\Resources\KeywordReplies\Schemas\KeywordReplyForm;
use App\Filament\Resources\KeywordReplies\Tables\KeywordRepliesTable;
use App\Models\KeywordReply;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class KeywordReplyResource extends Resource
{
    protected static ?string $model = KeywordReply::class;

    protected static ?string $modelLabel = 'auto reply';

    public static function form(Schema $schema): Schema
    {
        return KeywordReplyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return KeywordRepliesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKeywordReplies::route('/'),
            'create' => CreateKeywordReply::route('/create'),
            'edit' => EditKeywordReply::route('/{record}/edit'),
        ];
    }
}
