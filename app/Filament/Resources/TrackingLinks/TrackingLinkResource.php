<?php

namespace App\Filament\Resources\TrackingLinks;

use App\Filament\Resources\TrackingLinks\Pages\CreateTrackingLink;
use App\Filament\Resources\TrackingLinks\Pages\EditTrackingLink;
use App\Filament\Resources\TrackingLinks\Pages\ListTrackingLinks;
use App\Filament\Resources\TrackingLinks\Schemas\TrackingLinkForm;
use App\Filament\Resources\TrackingLinks\Tables\TrackingLinksTable;
use App\Models\TrackingLink;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class TrackingLinkResource extends Resource
{
    protected static ?string $model = TrackingLink::class;

    protected static ?string $modelLabel = 'tracking link';

    public static function form(Schema $schema): Schema
    {
        return TrackingLinkForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TrackingLinksTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTrackingLinks::route('/'),
            'create' => CreateTrackingLink::route('/create'),
            'edit' => EditTrackingLink::route('/{record}/edit'),
        ];
    }
}
