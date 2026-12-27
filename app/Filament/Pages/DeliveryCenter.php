<?php

namespace App\Filament\Pages;

use App\Models\Broadcast;
use App\Services\AuditLogger;
use App\Services\Broadcasts\BroadcastLifecycle;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class DeliveryCenter extends Page
{
    protected string $view = 'filament.pages.delivery-center';

    public function getTitle(): string
    {
        return 'Delivery';
    }

    public function getSubheading(): string
    {
        return 'Messages on their way, and anything that got stuck.';
    }

    protected function getViewData(): array
    {
        return [
            'counts' => DB::table('broadcast_recipients')->selectRaw('status,count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'campaigns' => Broadcast::where(fn ($q) => $q->whereIn('status', ['failed', 'preparing', 'sending', 'paused'])->orWhere(fn ($q) => $q->where('failed', '>', 0)->where('created_at', '>=', now()->subDays(30))))->latest()->limit(30)->get(),
            'inboxPending' => DB::table('telegram_updates')->where('status', 'pending')->count(),
            'inboxFailed' => DB::table('telegram_updates')->where('status', 'failed')->count(),
            'directMessages' => DB::table('direct_message_deliveries as d')->join('users as u', 'u.id', '=', 'd.user_id')->whereIn('d.status', ['pending', 'sending', 'failed'])->orderByDesc('d.created_at')->limit(20)->get(['d.user_id', 'd.status', 'd.last_error', 'u.first_name']),
            'failedJobs' => DB::table('failed_jobs')->count(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('retry_updates')->label('Retry incoming')->color('gray')->visible(fn () => auth()->user()->isOwner())->requiresConfirmation()->modalDescription('Process failed incoming messages again. Fix the cause first: part of the work may already have reached Telegram.')->action(function () {
            abort_unless(auth()->user()->isOwner(), 403);
            DB::table('telegram_updates')->where('status', 'failed')->update(['status' => 'pending', 'attempts' => 0, 'updated_at' => now()]);
            app(AuditLogger::class)->log('workspace.updates_retried');
            Artisan::call('workspace:recover');
        }), Action::make('recover')->label('Check and recover')->icon('heroicon-o-arrow-path')->visible(fn () => auth()->user()->isOwner())->requiresConfirmation()->modalDescription('Resume interrupted work. Messages already recorded as sent are never sent twice.')
            ->action(function () {
                abort_unless(auth()->user()->isOwner(), 403);
                Artisan::call('workspace:recover');
                Artisan::call('broadcasts:recover-stalled');
                app(AuditLogger::class)->log('workspace.recovered');
                Notification::make()->title('Everything is moving again')->success()->send();
            })];
    }

    public function retryFailed(int $id): void
    {
        abort_unless(auth()->user()->isOwner(), 403);
        $original = Broadcast::findOrFail($id);
        $ids = DB::table('broadcast_recipients')->where('broadcast_id', $id)->where('status', 'failed')->pluck('user_id')->all();
        if (! $ids) {
            Notification::make()->title('Nobody left to retry')->warning()->send();

            return;
        }
        $copy = app(BroadcastLifecycle::class)->duplicate($original);
        $copy->update(['name' => ($original->name ?? 'Campaign').' · retry', 'audience_filter' => ['user_ids' => $ids]]);
        app(AuditLogger::class)->log('campaign.retry_draft', $copy, ['original' => $id, 'recipients' => count($ids)]);
        Notification::make()->title('Retry draft created')->body('Review it in Campaigns, then send.')->success()->send();
    }
}
