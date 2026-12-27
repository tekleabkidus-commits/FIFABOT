<?php

namespace App\Filament\Resources\Broadcasts\Tables;

use App\Enums\BroadcastStatus;
use App\Enums\BroadcastType;
use App\Models\Broadcast;
use App\Services\AuditLogger;
use App\Services\Broadcasts\AudienceQuery;
use App\Services\Broadcasts\BroadcastLifecycle;
use App\Services\Broadcasts\BroadcastTestSender;
use App\Services\Broadcasts\CampaignValidator;
use App\Services\Broadcasts\InvalidBroadcastTransition;
use App\Services\SettingsService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BroadcastsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Campaign')->searchable()->weight('bold')->wrap()
                    ->state(fn (Broadcast $record): string => $record->displayName())
                    ->description(fn (Broadcast $record): ?string => match (true) {
                        filled($record->failure_reason) => $record->failure_reason,
                        $record->isRecurring() => 'Repeats '.($record->recurrence['frequency'] ?? ''),
                        default => Str::limit((string) $record->translations->first()?->text, 70) ?: null,
                    }),
                TextColumn::make('type')->visibleFrom('lg')
                    ->formatStateUsing(fn (BroadcastType $state): string => match ($state) {
                        BroadcastType::Standard => 'Message',
                        BroadcastType::MatchCard => 'Match promo',
                        BroadcastType::Poll => 'Poll',
                    }),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (BroadcastStatus $state): string => $state->label())
                    ->color(fn (BroadcastStatus $state): string => $state->tone()),
                TextColumn::make('when')->label('When')
                    ->state(fn (Broadcast $record) => $record->status === BroadcastStatus::Scheduled ? $record->scheduled_at : $record->started_at)
                    ->dateTime('j M, H:i', timezone: config('app.display_timezone'))->placeholder('—')->visibleFrom('sm'),
                TextColumn::make('sent')->label('Delivered')->numeric()->alignEnd(),
                TextColumn::make('clicks_count')->label('Taps')->counts('clicks')->numeric()->alignEnd()->visibleFrom('md'),
                TextColumn::make('blocked')->label('Blocked')->numeric()->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('failed')->label('Failed')->numeric()->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('skipped')->label('Skipped')->numeric()->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Created')->dateTime('j M Y', timezone: config('app.display_timezone'))->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No campaigns yet')
            ->emptyStateDescription('Press “New campaign” to write your first one.')
            ->recordActions([
                Action::make('approve')->label('Approve')->icon('heroicon-o-check-badge')
                    ->visible(fn (Broadcast $record) => auth()->user()->isOwner() && ! $record->approved_at && in_array($record->status, [BroadcastStatus::Draft, BroadcastStatus::Scheduled], true)
                        && app(AudienceQuery::class)->estimatedCount($record->audience_filter) >= (int) app(SettingsService::class)->get('campaigns.approval_threshold', 1000))
                    ->requiresConfirmation()->modalDescription('The campaign may then go out. Editing it later removes the approval.')
                    ->action(function (Broadcast $record) {
                        abort_unless(auth()->user()->isOwner(), 403);
                        DB::transaction(function () use ($record) {
                            $record = Broadcast::query()->lockForUpdate()->findOrFail($record->id);
                            abort_unless(in_array($record->status, [BroadcastStatus::Draft, BroadcastStatus::Scheduled], true), 409);
                            app(CampaignValidator::class)->validate($record);
                            $record->update(['approved_at' => now(), 'approved_by' => auth()->id(), 'failure_reason' => null]);
                            app(AuditLogger::class)->log('campaign.approved', $record);
                        });
                    }),
                Action::make('pause')->icon('heroicon-o-pause')->visible(fn (Broadcast $record) => $record->status === BroadcastStatus::Sending && auth()->user()->can('send', $record))->action(fn (Broadcast $record) => app(BroadcastLifecycle::class)->pause($record)),
                Action::make('resume')->icon('heroicon-o-play')->visible(fn (Broadcast $record) => $record->status === BroadcastStatus::Paused && auth()->user()->can('send', $record))->action(fn (Broadcast $record) => app(BroadcastLifecycle::class)->resume($record)),
                Action::make('send_now')
                    ->label('Send')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->visible(fn (Broadcast $record): bool => ! $record->isRecurring()
                        && in_array($record->status, [BroadcastStatus::Draft, BroadcastStatus::Scheduled], true)
                        && auth()->user()->can('send', $record))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Broadcast $record): string => number_format(app(AudienceQuery::class)->estimatedCount($record->audience_filter)).' people will get this now. Delivered messages cannot be taken back.')
                    ->action(function (Broadcast $record): void {
                        try {
                            app(BroadcastLifecycle::class)->start($record);
                            Notification::make()->title('Campaign is on its way')->success()->send();
                        } catch (InvalidBroadcastTransition $e) {
                            Notification::make()->title('Not sent yet')->body($e->getMessage())->warning()->send();
                        }
                    }),
                EditAction::make()
                    ->visible(fn (Broadcast $record): bool => in_array($record->status, [BroadcastStatus::Draft, BroadcastStatus::Scheduled], true)),
                ActionGroup::make([
                    Action::make('test_send')
                        ->label('Send test')
                        ->icon('heroicon-o-beaker')
                        ->visible(fn (Broadcast $record): bool => ! $record->status->isTerminal()
                            && auth()->user()->can('send', $record))
                        ->action(function (Broadcast $record): void {
                            $result = app(BroadcastTestSender::class)->send($record);
                            Notification::make()
                                ->title($result['recipients'] === 0
                                    ? 'Nobody is set to get tests yet (Settings › Advanced)'
                                    : "Test sent to {$result['sent']} of {$result['recipients']}")
                                ->status($result['recipients'] === 0 ? 'warning' : 'success')
                                ->send();
                        }),
                    Action::make('cancel')->label('Stop')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn (Broadcast $record): bool => in_array($record->status, [
                            BroadcastStatus::Scheduled, BroadcastStatus::Preparing,
                            BroadcastStatus::Sending, BroadcastStatus::Paused,
                        ], true) && auth()->user()->can('send', $record))
                        ->requiresConfirmation()
                        ->modalDescription('Stops right away. Messages already delivered stay delivered.')
                        ->action(function (Broadcast $record): void {
                            app(BroadcastLifecycle::class)->cancel($record);
                            Notification::make()->title("Stopped after {$record->refresh()->sent} messages")->success()->send();
                        }),
                    Action::make('duplicate')->label('Copy')
                        ->icon('heroicon-o-document-duplicate')
                        ->visible(fn (Broadcast $record): bool => auth()->user()->can('create', Broadcast::class))
                        ->action(function (Broadcast $record): void {
                            app(BroadcastLifecycle::class)->duplicate($record);
                            Notification::make()->title('Copied as a new draft')->success()->send();
                        }),
                    DeleteAction::make()
                        ->visible(fn (Broadcast $record): bool => $record->status === BroadcastStatus::Draft),
                ]),
            ]);
    }
}
