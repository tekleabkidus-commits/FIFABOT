<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Broadcasts\BroadcastScheduler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ProcessDueBroadcasts extends Command
{
    protected $signature = 'broadcasts:process-due';

    protected $description = 'Promote due scheduled broadcasts and materialize recurring occurrences';

    public function handle(BroadcastScheduler $scheduler): int
    {
        $startedAt = now()->toIso8601String();
        Cache::put('campaigns:heartbeat:broadcasts', ['started_at' => $startedAt, 'status' => 'running'], now()->addDays(7));

        try {
            $result = $scheduler->processDue();
        } catch (Throwable $e) {
            Cache::put('campaigns:heartbeat:broadcasts', ['started_at' => $startedAt, 'finished_at' => now()->toIso8601String(), 'status' => 'error'], now()->addDays(7));
            throw $e;
        }

        $status = $result['errors'] > 0 ? 'error' : 'ok';
        Cache::put('campaigns:heartbeat:broadcasts', [
            'started_at' => $startedAt, 'finished_at' => now()->toIso8601String(), 'status' => $status, ...$result,
        ], now()->addDays(7));

        $this->info("Started: {$result['started']}, recurring occurrences materialized: {$result['materialized']}, blocked: {$result['blocked']}, errors: {$result['errors']}");

        return $result['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
