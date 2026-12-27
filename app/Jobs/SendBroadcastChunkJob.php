<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\BroadcastStatus;
use App\Models\Broadcast;
use App\Services\Broadcasts\AudienceSnapshot;
use App\Services\Broadcasts\BroadcastChunkSender;
use App\Services\Broadcasts\BroadcastLifecycle;
use App\Services\Broadcasts\InvalidBroadcastTransition;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one leased chunk, then queues the next. A campaign runs in a few
 * parallel "lanes" so Telegram latency does not cap throughput; the lane is
 * part of the unique id, so at most one job per lane ever waits in the queue
 * and recovery or wake-ups cannot multiply the chains.
 */
class SendBroadcastChunkJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** The first lane also opens the others and wakes the campaign for held messages. */
    private const LEAD_LANE = 0;

    /** Held recipients are re-checked at least this often. */
    private const MAX_WAKE_SECONDS = 600;

    public int $timeout = 600;

    public int $tries = 3;

    /** A lost job frees its lane after this long; must exceed MAX_WAKE_SECONDS. */
    public int $uniqueFor = 900;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(
        public readonly int $broadcastId,
        public readonly int $lane = self::LEAD_LANE,
    ) {}

    public function uniqueId(): string
    {
        return $this->broadcastId.':'.$this->lane;
    }

    public function handle(
        AudienceSnapshot $snapshot,
        BroadcastChunkSender $sender,
        BroadcastLifecycle $lifecycle,
    ): void {
        $broadcast = Broadcast::query()->find($this->broadcastId);

        if ($broadcast === null) {
            return;
        }

        // Cancellation / pause check per batch (spec §7).
        if ($broadcast->status !== BroadcastStatus::Sending) {
            if ($broadcast->status === BroadcastStatus::Cancelled) {
                $snapshot->cleanup($broadcast->id);
            }

            return;
        }

        if (! $broadcast->snapshot_built_at) {
            $lifecycle->fail($broadcast, 'Audience ledger is missing. Review the campaign before creating a new send.');

            return;
        }

        $size = (int) config('telegram.broadcast_chunk_size');
        $entries = $snapshot->claimBatch($broadcast->id, gethostname().':'.getmypid(), $size);

        if ($entries === []) {
            $this->settle($broadcast, $snapshot, $lifecycle);

            return;
        }

        if ($this->lane === self::LEAD_LANE && count($entries) === $size) {
            $this->openOtherLanes();
        }

        $sender->sendChunk($broadcast, $entries);

        $this->queueLane($this->lane);
    }

    /**
     * Nothing is claimable. Complete ONLY when nothing is outstanding: rows
     * held by another live worker keep the campaign open, so a crash can never
     * make it look finished (broadcasts:recover-stalled revives the chain).
     */
    private function settle(Broadcast $broadcast, AudienceSnapshot $snapshot, BroadcastLifecycle $lifecycle): void
    {
        if ($snapshot->outstanding($broadcast->id) === 0) {
            try {
                $lifecycle->complete($broadcast);
            } catch (InvalidBroadcastTransition) {
                // Another lane finished the campaign a moment earlier.
            }

            return;
        }

        $next = $snapshot->nextDueAt($broadcast->id);

        if ($next !== null && ! $this->runsInline()) {
            $this->queueLane(self::LEAD_LANE, (int) min(self::MAX_WAKE_SECONDS, max(5, now()->diffInSeconds($next))));
        }
    }

    private function openOtherLanes(): void
    {
        if ($this->runsInline()) {
            return;
        }

        for ($lane = self::LEAD_LANE + 1; $lane < (int) config('telegram.broadcast_lanes'); $lane++) {
            $this->queueLane($lane);
        }
    }

    private function queueLane(int $lane, ?int $delaySeconds = null): void
    {
        self::dispatch($this->broadcastId, $lane)
            ->onQueue(config('telegram.queues.broadcast'))
            ->delay($delaySeconds);
    }

    private function runsInline(): bool
    {
        return config('queue.default') === 'sync';
    }
}
