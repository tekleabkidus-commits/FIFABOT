<?php

namespace App\Filament\Resources\Automations;

use App\Filament\Resources\Automations\Pages\CreateAutomation;
use App\Filament\Resources\Automations\Pages\EditAutomation;
use App\Filament\Resources\Automations\Pages\ListAutomations;
use App\Filament\Resources\Automations\Schemas\AutomationForm;
use App\Models\Automation;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class AutomationResource extends Resource
{
    protected static ?string $model = Automation::class;

    protected static ?string $modelLabel = 'automation';

    public static function form(Schema $schema): Schema
    {
        return AutomationForm::configure($schema);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['steps.translations', 'steps.mediaFile'])->withCount('userStates');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAutomations::route('/'),
            'create' => CreateAutomation::route('/create'),
            'edit' => EditAutomation::route('/{record}/edit'),
        ];
    }
}
