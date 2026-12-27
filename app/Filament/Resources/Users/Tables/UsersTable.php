<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('first_name')->label('Name')->weight('bold')->placeholder('Unnamed member')
                    ->description(fn (User $record): string => $record->username ? '@'.$record->username : (string) $record->tg_chat_id)
                    ->searchable(query: fn (Builder $query, string $search) => $query->matching($search)),
                TextColumn::make('status')->badge()
                    ->state(fn (User $record): string => match (true) {
                        $record->blocked_bot => 'Blocked the bot',
                        ! $record->marketing_subscribed => 'Promotions off',
                        default => 'Active',
                    })
                    ->color(fn (string $state): string => ['Blocked the bot' => 'danger', 'Promotions off' => 'gray'][$state] ?? 'success'),
                TextColumn::make('last_active_at')->label('Last seen')->since()->placeholder('Never')->sortable(),
                TextColumn::make('source')->label('Came from')->placeholder('Direct')->visibleFrom('md'),
                TextColumn::make('joined_at')->label('Joined')->dateTime('j M Y', timezone: config('app.display_timezone'))->sortable()->visibleFrom('md'),
                IconColumn::make('in_channel')->label('In channel')->boolean()->falseIcon('heroicon-o-minus')->falseColor('gray')->visibleFrom('lg'),
                TextColumn::make('tg_chat_id')->label('Telegram ID')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->searchPlaceholder('Name, @username or ID')
            ->filters([
                SelectFilter::make('source')->label('Came from')
                    ->options(fn (): array => User::query()
                        ->whereNotNull('source')
                        ->distinct()
                        ->pluck('source', 'source')
                        ->all()),
                TernaryFilter::make('blocked_bot')->label('Blocked the bot'),
                TernaryFilter::make('in_channel')->label('Channel member'),
                Filter::make('active_7d')
                    ->label('Active in last 7 days')
                    ->query(fn (Builder $query): Builder => $query->where('last_active_at', '>=', now()->subDays(7))),
            ])
            ->defaultSort('joined_at', 'desc')
            ->recordUrl(fn (User $record): string => UserResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Nobody here yet')
            ->emptyStateDescription('People appear as soon as they press Start in the bot.');
    }
}
