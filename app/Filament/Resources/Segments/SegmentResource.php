<?php

declare(strict_types=1);

namespace App\Filament\Resources\Segments;

use App\Models\AudienceSegment;
use App\Services\Broadcasts\AudienceQuery;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SegmentResource extends Resource
{
    protected static ?string $model = AudienceSegment::class;

    protected static ?string $modelLabel = 'audience';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Audience')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Name')
                        ->placeholder('e.g. Recently active members')
                        ->required()
                        ->maxLength(200),
                    Textarea::make('description')
                        ->label('Description')
                        ->placeholder('Optional')
                        ->rows(3)
                        ->maxLength(500),
                ]),
            Section::make('Who is in it')
                ->description('People who blocked the bot or switched promotions off are always left out.')
                ->columns(2)
                ->schema([
                    TextInput::make('filter.active_last_days')
                        ->label('Active in the last … days')
                        ->numeric()
                        ->minValue(1),
                    TextInput::make('filter.inactive_days')
                        ->label('Quiet for at least … days')
                        ->numeric()
                        ->minValue(1),
                    TextInput::make('filter.source')
                        ->label('Came from')
                        ->placeholder('Anywhere')
                        ->maxLength(100),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')
                ->searchable()
                ->description(fn (AudienceSegment $record) => $record->description),
            TextColumn::make('audience')
                ->state(fn (AudienceSegment $record) => app(AudienceQuery::class)->estimatedCount($record->filter))
                ->numeric()
                ->label('People'),
            TextColumn::make('updated_at')->label('Changed')->since()->visibleFrom('md'),
        ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No audiences yet')
            ->emptyStateDescription('Save a group once and pick it in any campaign.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSegments::route('/')];
    }
}
