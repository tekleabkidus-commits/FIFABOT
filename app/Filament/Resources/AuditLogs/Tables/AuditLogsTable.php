<?php

namespace App\Filament\Resources\AuditLogs\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AuditLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('When')
                    ->dateTime('j M Y, H:i', timezone: config('app.display_timezone'))
                    ->sortable(),
                TextColumn::make('admin.name')
                    ->label('Who')->weight('bold')
                    ->placeholder('System'),
                TextColumn::make('action')->label('Did what')->searchable()
                    ->formatStateUsing(fn (string $state): string => ucfirst(str_replace(['.', '_'], ' ', $state))),
                TextColumn::make('subject_type')
                    ->label('On')
                    ->formatStateUsing(fn (?string $state, $record): string => $state === null
                        ? '—'
                        : class_basename($state).' #'.$record->subject_id),
            ])
            ->filters([
                SelectFilter::make('admin_id')
                    ->label('Who')
                    ->relationship('admin', 'name'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([]);
    }
}
