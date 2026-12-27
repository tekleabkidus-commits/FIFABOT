<?php

namespace App\Filament\Resources\MenuItems\Tables;

use App\Enums\BotLanguage;
use App\Enums\MenuActionType;
use App\Models\MenuItem;
use App\Services\AuditLogger;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Tree editing (spec §5.2): rows are scoped per level via the Parent filter
 * (default: main menu) and drag-reorderable within that level. Duplicate
 * copies an item + translations; the preview action shows the Telegram look.
 */
class MenuItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->weight('bold')
                    ->label('Button')
                    ->state(fn (MenuItem $record): string => $record->translations
                        ->firstWhere('lang', BotLanguage::En)?->label ?? "Item #{$record->id}"),
                TextColumn::make('action_type')
                    ->label('Action')
                    ->label('When tapped')
                    ->formatStateUsing(fn (MenuActionType $state): string => match ($state) {
                        MenuActionType::Reply => 'Sends a reply',
                        MenuActionType::Submenu => 'Opens more buttons',
                        MenuActionType::Url => 'Opens a link',
                        MenuActionType::Webapp => 'Opens the Mini App',
                        MenuActionType::Invite => 'Gives an invite link',
                    }),
                ToggleColumn::make('is_active')
                    ->label('On')
                    ->afterStateUpdated(fn (MenuItem $record, bool $state) => app(AuditLogger::class)->log('menu_item.toggled', $record, ['is_active' => $state]))
                    ->disabled(fn (): bool => auth()->user()->isViewer()),
            ])
            ->filters([
                SelectFilter::make('parent_id')
                    ->label('Level')
                    ->placeholder('First level')
                    ->options(fn (): array => MenuItem::query()
                        ->where('action_type', MenuActionType::Submenu)
                        ->with('translations')
                        ->get()
                        ->mapWithKeys(fn (MenuItem $item) => [
                            $item->id => 'Inside: '.($item->translations->firstWhere('lang', BotLanguage::En)?->label ?? "#{$item->id}"),
                        ])
                        ->all())
                    ->query(fn ($query, array $data) => $data['value'] === null
                        ? $query->whereNull('parent_id')
                        : $query->where('parent_id', $data['value'])),
            ])
            ->reorderable('position')
            ->paginated(false)
            ->defaultSort('position')
            ->emptyStateHeading('No extra buttons')
            ->emptyStateDescription('Add your own buttons below the main ones.')
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('duplicate')->label('Copy')
                        ->icon('heroicon-o-document-duplicate')
                        ->authorize(fn (): bool => auth()->user()->can('create', MenuItem::class))
                        ->action(function (MenuItem $record): void {
                            $copy = $record->replicate();
                            $copy->is_active = false;
                            $copy->save();

                            app(AuditLogger::class)->log('menu_item.duplicated', $copy, ['original' => $record->id]);

                            foreach ($record->translations as $translation) {
                                $copy->translations()->create($translation->only(['lang', 'label', 'reply_text']));
                            }
                        }),
                    DeleteAction::make(),
                ]),
            ]);
    }
}
