<?php

namespace App\Filament\Resources\KeywordReplies\Tables;

use App\Enums\KeywordMatchType;
use App\Models\KeywordReply;
use App\Services\AuditLogger;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class KeywordRepliesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('keywords')
                    ->label('When someone writes')->weight('bold')->wrap()
                    ->state(fn ($record): string => $record->match_type === KeywordMatchType::Any
                        ? 'Any message'
                        : implode(', ', $record->keywords ?? [])),
                TextColumn::make('match_type')->label('Match')->visibleFrom('md')
                    ->formatStateUsing(fn (KeywordMatchType $state): string => match ($state) {
                        KeywordMatchType::Exact => 'Whole message',
                        KeywordMatchType::Contains => 'Somewhere in it',
                        KeywordMatchType::Any => 'Anything else',
                    }),
                TextColumn::make('translations.reply_text')
                    ->label('The bot answers')
                    ->limit(60)
                    ->listWithLineBreaks()
                    ->limitList(1),
                ToggleColumn::make('is_active')
                    ->label('On')
                    ->afterStateUpdated(fn (KeywordReply $record, bool $state) => app(AuditLogger::class)->log('keyword_reply.toggled', $record, ['is_active' => $state]))
                    ->disabled(fn (): bool => auth()->user()->isViewer()),
            ])
            ->defaultSort('position')
            ->emptyStateHeading('No auto replies yet')
            ->emptyStateDescription('Answer common questions automatically, day and night.')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
