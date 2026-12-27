@php $tz = config('app.display_timezone'); $date = fn ($value) => $value?->timezone($tz)->format('j M Y') ?? '—'; @endphp
<div class="kb-details">
    <div class="kb-details-top">
        <x-kb.avatar :name="$user->first_name" size="lg" />
        <strong>{{ $user->first_name ?: 'Unnamed member' }}</strong>
        <small>{{ $user->username ? '@'.$user->username : 'No username' }}</small>
        <div class="kb-row">
            @if ($user->blocked_bot)<x-kb.badge tone="danger">Blocked the bot</x-kb.badge>
            @elseif ($user->marketing_subscribed)<x-kb.badge tone="success">Gets promotions</x-kb.badge>
            @else<x-kb.badge>Promotions off</x-kb.badge>@endif
            @if ($user->in_channel)<x-kb.badge tone="info">In channel</x-kb.badge>@endif
        </div>
    </div>
    <dl class="kb-facts">
        <div><dt>Telegram ID</dt><dd>{{ $user->tg_chat_id }}</dd></div>
        <div><dt>Joined</dt><dd>{{ $date($user->joined_at) }}</dd></div>
        <div><dt>Came from</dt><dd>{{ $user->source ?: ($user->referred_by_user_id ? 'A friend’s invite' : 'Direct') }}</dd></div>
        <div><dt>Interested in</dt><dd>{{ $user->topics ? implode(', ', array_map('ucfirst', $user->topics)) : 'Everything' }}</dd></div>
        <div><dt>Promotions per day</dt><dd>up to {{ min($user->daily_message_limit, app(\App\Services\ContactPolicy::class)->dailyLimit()) }}</dd></div>
        @foreach ($facts ?? [] as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach
    </dl>
    <section>
        <h3>Team note</h3>
        @if ($editingNote)
            <textarea wire:model="noteDraft" maxlength="4000" rows="4" aria-label="Team note" placeholder="Only your team sees this"></textarea>
            @error('noteDraft')<p class="kb-error" role="alert">{{ $message }}</p>@enderror
            <div class="kb-row"><button type="button" class="kb-btn is-primary" wire:click="saveNote">Save</button><button type="button" class="kb-btn" wire:click="cancelNote">Cancel</button></div>
        @else
            @if ($user->support_note)<p class="kb-note">{{ $user->support_note }}</p>@endif
            @unless (auth()->user()->isViewer())<button type="button" class="kb-link" wire:click="startNote">{{ $user->support_note ? 'Edit note' : 'Add a note' }}</button>@endunless
        @endif
    </section>
    <section>
        <h3>Campaigns received</h3>
        @forelse ($recentCampaigns as $campaign)
            <div class="kb-mini"><span>{{ $campaign->name ?: 'Campaign #'.$campaign->broadcast_id }}</span><small>{{ $campaign->sent_at ? \Illuminate\Support\Carbon::parse($campaign->sent_at)->timezone($tz)->format('j M') : ucfirst($campaign->status) }}</small></div>
        @empty
            <p class="kb-muted">None yet.</p>
        @endforelse
    </section>
</div>
