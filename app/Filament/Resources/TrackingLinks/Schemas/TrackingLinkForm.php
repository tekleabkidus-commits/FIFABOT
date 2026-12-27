<?php

namespace App\Filament\Resources\TrackingLinks\Schemas;

use App\Models\TrackingLink;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class TrackingLinkForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->label('Code')->placeholder('facebook-derby')
                    ->required()
                    ->regex(TrackingLink::CODE_PATTERN)
                    ->unique(ignoreRecord: true)
                    ->maxLength(64)
                    // Spec §5.6: immutable once traffic exists — attribution never rewrites.
                    ->disabled(fn (?TrackingLink $record): bool => $record !== null
                        && ($record->clicks_count > 0 || $record->joins_count > 0))
                    ->helperText('The end of the link. Letters, numbers, - and _. Fixed once someone uses it.'),
                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->maxLength(255),
                Textarea::make('description')
                    ->rows(2)
                    ->maxLength(1000),
                Toggle::make('is_active')->label('On')
                    ->default(true)
                    ->inline(false)
                    ->helperText('A link that is off stops working for new visitors.'),
            ]);
    }
}
