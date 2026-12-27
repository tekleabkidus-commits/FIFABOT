<?php

namespace App\Filament\Resources\Polls\Tables;

use App\Models\Poll;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PollsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('question')->label('Question')->weight('bold')->wrap()
                    ->state(fn (Poll $record): string => $record->question['en'] ?? '?')
                    ->limit(60),
                TextColumn::make('sent')
                    ->label('Delivered')
                    ->state(fn (Poll $record): string => number_format($record->instances()->count())),
                TextColumn::make('votes')
                    ->state(fn (Poll $record): string => number_format(array_sum(array_map('intval', (array) $record->answer_counts)))),
                IconColumn::make('is_anonymous')->label('Anonymous')->boolean(),
                TextColumn::make('created_at')->label('Created')
                    ->dateTime('j M Y', timezone: config('app.display_timezone'))
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateIcon('heroicon-o-chart-bar')
            ->emptyStateHeading('No polls yet')
            ->emptyStateDescription('Press “New campaign” and choose Poll.')
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([]);
    }
}
