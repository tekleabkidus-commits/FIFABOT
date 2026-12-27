<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Automations\AutomationEnroller;
use App\Services\Automations\AutomationRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RunAutomations extends Command
{
    protected $signature = 'automations:run';

    protected $description = 'Enroll inactive-trigger users and dispatch due automation steps';

    public function handle(AutomationEnroller $enroller, AutomationRunner $runner): int
    {
        $startedAt = now()->toIso8601String();
        Cache::put('campaigns:heartbeat:automations', ['started_at' => $startedAt, 'status' => 'running'], now()->addDays(7));

        $results = [];
        $errors = 0;
        // A failed enrollment query must not stop existing journeys or
        // prevent recovery of durable deliveries.
        foreach ([
            'inactive_enrollments' => fn () => $enroller->enrollInactive(),
            'steps_dispatched' => fn () => $runner->runDue(),
            'deliveries_recovered' => fn () => $runner->recoverStalled(),
        ] as $phase => $run) {
            try {
                $results[$phase] = $run();
                $this->info($phase.': '.$results[$phase]);
            } catch (Throwable $e) {
                $errors++;
                $results[$phase] = null;
                report($e);
                $this->error($phase.' failed ('.$e::class.'); other phases will continue.');
            }
        }

        Cache::put('campaigns:heartbeat:automations', [
            'started_at' => $startedAt, 'finished_at' => now()->toIso8601String(),
            'status' => $errors ? 'error' : 'ok', 'errors' => $errors, ...$results,
        ], now()->addDays(7));

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
