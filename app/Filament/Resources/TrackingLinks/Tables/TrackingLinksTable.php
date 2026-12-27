<?php

namespace App\Filament\Resources\TrackingLinks\Tables;

use App\Models\TrackingLink;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TrackingLinksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Name')->searchable()->weight('bold')->description(fn (TrackingLink $record): string => $record->code),
                TextColumn::make('short_link')
                    ->label('Link to share')
                    ->state(fn (TrackingLink $record): string => url('/r/'.$record->code))
                    ->copyable()
                    ->copyMessage('Link copied'),
                TextColumn::make('deep_link')
                    ->label('Direct Telegram link')
                    ->state(fn (TrackingLink $record): string => 'https://t.me/'.config('telegram.bot_username').'?start='.$record->code)
                    ->copyable()
                    ->copyMessage('Deep link copied')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('clicks_count')->label('Clicks')->numeric()->sortable(),
                TextColumn::make('joins_count')->label('Joined')->numeric()->sortable(),
                TextColumn::make('conversion')
                    ->label('Rate')->visibleFrom('md')
                    ->state(fn (TrackingLink $record): string => $record->conversionRate() === null
                        ? '—'
                        : $record->conversionRate().'%'),
                IconColumn::make('is_active')->label('On')->boolean(),
            ])
            ->defaultSort('clicks_count', 'desc')
            ->emptyStateHeading('No tracking links yet')
            ->emptyStateDescription('Make one link per place you advertise, and see which brings people.')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (TrackingLink $record): bool => $record->clicks_count === 0 && $record->joins_count === 0),
            ]);
    }
}
