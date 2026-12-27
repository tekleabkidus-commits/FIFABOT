<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Automation;
use App\Models\AutomationStepDelivery;
use App\Models\AutomationUserState;
use App\Models\Broadcast;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

class DiagnoseCampaigns extends Command
{
    protected $signature = 'campaigns:diagnose';

    protected $description = 'Read-only scheduler, campaign, automation and queue health; sends no messages';

    public function handle(): int
    {
        $this->line('Campaign diagnostics — UTC '.now()->toIso8601String());
        $this->line('Display timezone: '.config('app.display_timezone'));
        $this->line('Cache: '.config('cache.default').'; queue connection: '.config('queue.default'));
        $this->line('Media disk: '.config('filesystems.default'));

        foreach (['broadcasts', 'automations'] as $task) {
            $heartbeat = Cache::get('campaigns:heartbeat:'.$task);
            $this->line($task.' last invocation: '.($heartbeat ? json_encode($heartbeat, JSON_UNESCAPED_SLASHES) : 'not recorded'));
        }
        $this->line('A manual invocation also updates its heartbeat; an absent heartbeat alone is not proof of failure.');

        $this->newLine();
        $due = Broadcast::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now());
        $this->line('Due scheduled campaigns: '.(clone $due)->count());
        $this->line('Due recurring templates: '.(clone $due)->whereNotNull('recurrence')->count());
        foreach (['preparing', 'sending', 'failed'] as $status) {
            $this->line('Broadcasts '.$status.': '.Broadcast::query()->where('status', $status)->count());
        }
        foreach ((clone $due)->orderBy('scheduled_at')->limit(20)->get() as $campaign) {
            $this->line('Due #'.$campaign->id.' at '.$campaign->scheduled_at?->toIso8601String()
                .'; recurring='.($campaign->isRecurring() ? 'yes' : 'no')
                .'; approved='.($campaign->approved_at ? 'yes' : 'no')
                .'; recorded blocker='.($campaign->failure_reason ? 'yes (see Campaigns status)' : 'no'));
        }

        $this->newLine();
        $this->line('Active automations: '.Automation::query()->where('is_active', true)->count());
        $this->line('Due active enrollment steps: '.AutomationUserState::query()->where('status', 'active')
            ->where('next_step_at', '<=', now())->whereHas('automation', fn ($q) => $q->where('is_active', true))->count());
        $this->line('Parked active enrollments: '.AutomationUserState::query()->where('status', 'active')->whereNull('next_step_at')->count());
        foreach (['queued', 'sending', 'sent', 'failed'] as $status) {
            $this->line('Automation deliveries '.$status.': '.AutomationStepDelivery::query()->where('status', $status)->count());
        }
        foreach (Automation::query()->withCount(['steps', 'userStates'])->orderBy('id')->limit(30)->get() as $automation) {
            $this->line('Automation #'.$automation->id.' trigger='.$automation->trigger->value
                .'; active='.($automation->is_active ? 'yes' : 'no')
                .'; steps='.$automation->steps_count.'; enrollments='.$automation->user_states_count);
        }

        $this->newLine();
        foreach (array_unique([...array_values(config('telegram.queues')), 'default']) as $lane) {
            try {
                $this->line('Queue '.$lane.' size: '.Queue::connection()->size($lane));
            } catch (Throwable $e) {
                $this->warn('Queue '.$lane.' unavailable ('.$e::class.')');
            }
        }
        $this->line('Failed jobs: '.DB::table('failed_jobs')->count());
        $this->line('Queue size does not prove a worker is running. Use fifabot:diagnose for no-op worker probes.');

        return self::SUCCESS;
    }
}
