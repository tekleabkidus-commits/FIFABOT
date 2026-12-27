<x-filament-panels::page>
    <div @class(['kb-inbox', 'has-chat' => $selectedUser, 'has-details' => $showDetails])>
        <aside class="kb-inbox-list" aria-label="Conversations">
            <header>
                <h1>Inbox</h1>
                <x-kb.segmented :options="['active' => 'Open', 'closed' => 'Done', 'all' => 'All']" :current="$statusFilter" method="filterBy" label="Which chats" />
                <label class="kb-search"><x-kb.icon name="magnifying-glass" /><input type="search" wire:model.live.debounce.350ms="search" placeholder="Name, @username or ID" aria-label="Search people"></label>
            </header>
            <div class="kb-inbox-rows" wire:poll.20s>
                @forelse ($people as $person)
                    @php $last = $person->telegramMessages->first(); $waiting = (int) ($awaitingReply[$person->id] ?? 0); @endphp
                    <button type="button" class="kb-person" wire:key="person-{{ $person->id }}" wire:click="selectConversation({{ $person->id }})" @if ($selectedUser?->id === $person->id) aria-current="true" @endif>
                        <x-kb.avatar :name="$person->first_name" />
                        <span>
                            <span><strong>{{ $person->first_name ?: 'Unnamed member' }}</strong><time>{{ ($last?->sent_at ?? $person->last_active_at)?->diffForHumans(short: true, syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</time></span>
                            <span><small>{{ $last ? ($last->text ?: ucfirst($last->type)) : 'No messages yet' }}</small>@if ($waiting && $person->support_status !== 'closed')<b title="{{ $waiting }} unanswered">{{ $waiting > 99 ? '99+' : $waiting }}</b>@endif</span>
                        </span>
                    </button>
                @empty
                    @if (trim($search) !== '')
                        <x-kb.empty icon="magnifying-glass" title="Nobody found">Try a name, @username or Telegram ID.</x-kb.empty>
                    @elseif ($statusFilter === 'active')
                        <x-kb.empty icon="check-circle" title="Inbox zero">Everyone has an answer.</x-kb.empty>
                    @else
                        <x-kb.empty icon="chat-bubble-left-right" title="No chats here">Messages to the bot appear here.</x-kb.empty>
                    @endif
                @endforelse
                @if ($people->count() >= $conversationLimit && $conversationLimit < 500)
                    <button class="kb-btn kb-more" type="button" wire:click="showMoreConversations">Show more</button>
                @endif
            </div>
        </aside>
        <section class="kb-inbox-chat" aria-label="Conversation">
            @include('filament.partials.conversation-thread', ['user' => $selectedUser, 'inbox' => true])
        </section>
        @if ($selectedUser)
            <aside class="kb-inbox-details" aria-label="About this person">
                @include('filament.partials.person-details', ['user' => $selectedUser])
            </aside>
        @endif
    </div>
</x-filament-panels::page>
