<x-filament-panels::page>
    <div class="kb-stats">
        <x-kb.stat label="Waiting to send" :value="number_format(($counts['ready'] ?? 0) + ($counts['processing'] ?? 0))" />
        <x-kb.stat label="Delivered" :value="number_format($counts['sent'] ?? 0)" />
        <x-kb.stat label="Failed" :value="number_format($counts['failed'] ?? 0)" />
        <x-kb.stat label="Incoming, not handled yet" :value="number_format($inboxPending)" :hint="$inboxFailed ? number_format($inboxFailed).' failed' : null" />
    </div>
    @if ($failedJobs)
        <div class="kb-notice is-warning"><x-kb.icon name="exclamation-triangle" /><p><strong>{{ number_format($failedJobs) }} background {{ $failedJobs === 1 ? 'job' : 'jobs' }} failed.</strong> “Check and recover” safely resumes interrupted work.</p></div>
    @endif
    <x-kb.card title="Campaigns to look at" flush>
        @forelse ($campaigns as $campaign)
            <div class="kb-line">
                <div><strong>{{ $campaign->displayName() }}</strong><small>{{ number_format($campaign->sent) }} delivered{{ $campaign->failed ? ' · '.number_format($campaign->failed).' failed' : '' }}{{ $campaign->failure_reason ? ' · '.$campaign->failure_reason : '' }}</small></div>
                <x-kb.badge :tone="$campaign->status->tone()">{{ $campaign->status->label() }}</x-kb.badge>
                @if (auth()->user()->isOwner() && $campaign->failed)
                    <button type="button" class="kb-btn" wire:click="retryFailed({{ $campaign->id }})" wire:loading.attr="disabled" wire:confirm="Create a draft for only the people it failed for? You review it before it sends.">Retry failed</button>
                @endif
            </div>
        @empty
            <x-kb.empty icon="check-circle" title="Every campaign is healthy" />
        @endforelse
    </x-kb.card>
    @if ($directMessages->isNotEmpty())
        <x-kb.card title="Replies on their way" flush>
            @foreach ($directMessages as $message)
                <div class="kb-line">
                    <div><a href="{{ \App\Filament\Resources\Users\UserResource::getUrl('view', ['record' => $message->user_id]) }}" wire:navigate><strong>{{ $message->first_name ?: 'Member' }}</strong></a><small>{{ $message->last_error ?: 'Waiting for Telegram' }}</small></div>
                    <x-kb.badge :tone="$message->status === 'failed' ? 'danger' : 'warning'">{{ ucfirst($message->status) }}</x-kb.badge>
                </div>
            @endforeach
        </x-kb.card>
    @endif
</x-filament-panels::page>
