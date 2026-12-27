@php $tz = config('app.display_timezone'); $inbox ??= false; @endphp
@if (! $user)
    <x-kb.empty icon="chat-bubble-left-right" title="Pick a conversation">It opens here.</x-kb.empty>
@else
    <div class="kb-chat" wire:key="chat-{{ $user->id }}">
        <header>
            @if ($inbox)<button type="button" class="kb-iconbtn kb-chat-back" wire:click="backToList" aria-label="Back to all chats"><x-kb.icon name="arrow-left" /></button>@endif
            <x-kb.avatar :name="$user->first_name" />
            <div>
                <a href="{{ \App\Filament\Resources\Users\UserResource::getUrl('view', ['record' => $user]) }}" wire:navigate>{{ $user->first_name ?: 'Unnamed member' }}</a>
                <small>{{ $user->username ? '@'.$user->username.' · ' : '' }}{{ $user->last_active_at ? 'active '.$user->last_active_at->diffForHumans() : 'never active' }}</small>
            </div>
            <div class="kb-row">
                @can('message', $user)
                    @if ($user->support_status === 'closed')
                        <button type="button" class="kb-btn" wire:click="reopenSelectedConversation" wire:loading.attr="disabled">Reopen</button>
                    @else
                        <button type="button" class="kb-btn" wire:click="resolveSelectedConversation" wire:loading.attr="disabled"><x-kb.icon name="check" />Mark done</button>
                    @endif
                @endcan
                @if ($inbox)<button type="button" class="kb-iconbtn" wire:click="toggleDetails" aria-label="About this person" aria-pressed="{{ $showDetails ? 'true' : 'false' }}"><x-kb.icon name="information-circle" /></button>@endif
            </div>
        </header>
        <div class="kb-chat-log" role="log" aria-label="Messages" tabindex="0" wire:poll.12s
            x-data="{ stick: true, down() { if (this.stick) this.$el.scrollTop = this.$el.scrollHeight } }"
            x-init="down(); new MutationObserver(() => down()).observe($el, { childList: true, subtree: true })"
            x-on:scroll.passive="stick = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 80">
            @if ($messages->count() >= $this->messageLimit && $this->messageLimit < 500)
                <button class="kb-btn kb-more" wire:click="loadEarlierMessages" type="button">Earlier messages</button>
            @endif
            @php $previousDay = null; @endphp
            @forelse ($messages as $message)
                @php
                    $sentAt = $message->sent_at?->timezone($tz);
                    $day = $sentAt?->toDateString();
                    $ours = $message->direction === \App\Enums\MessageDirection::AdminOutbound;
                @endphp
                @if ($day !== $previousDay)
                    <div class="kb-day" wire:key="day-{{ $day }}">{{ $sentAt?->isToday() ? 'Today' : ($sentAt?->isYesterday() ? 'Yesterday' : $sentAt?->format('j M Y')) }}</div>
                    @php $previousDay = $day; @endphp
                @endif
                <div @class(['kb-msg', 'is-ours' => $ours]) wire:key="message-{{ $message->id }}">
                    @if ($message->type !== 'text')<em>{{ ucfirst(str_replace('_', ' ', $message->type)) }}</em>@endif
                    @if (filled($message->text))<p dir="auto">{{ $message->text }}</p>@endif
                    <time>{{ $ours && $message->admin ? $message->admin->name.' · ' : '' }}{{ $sentAt?->format('H:i') }}</time>
                </div>
            @empty
                <x-kb.empty icon="chat-bubble-left" title="No messages yet">What this person writes to the bot appears here.</x-kb.empty>
            @endforelse
        </div>
        @cannot('message', $user)
            <p class="kb-chat-note">Read-only access: you can read chats but not reply.</p>
        @elseif ($user->blocked_bot)
            <p class="kb-chat-note">This person blocked the bot, so replies cannot reach them.</p>
        @else
            <form class="kb-composer" wire:submit="submitReply" x-data x-on:keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); $wire.submitReply() }">
                @if ($inbox)
                    <div class="kb-quick" aria-label="Quick replies">
                        @foreach (['payment' => 'Payment', 'bonus' => 'Bonus', 'account' => 'Account', 'withdrawal' => 'Withdrawal'] as $key => $label)
                            <button type="button" wire:click="useQuickReply('{{ $key }}')">{{ $label }}</button>
                        @endforeach
                    </div>
                @endif
                <div>
                    <label class="kb-sr" for="kb-reply-{{ $user->id }}">Type a message</label>
                    <textarea id="kb-reply-{{ $user->id }}" wire:model="reply" rows="1" maxlength="4000" placeholder="Type a message" dir="auto"></textarea>
                    <button type="submit" class="kb-send" wire:loading.attr="disabled" wire:target="submitReply" aria-label="Send"><x-kb.icon name="paper-airplane" solid /></button>
                </div>
                @error('reply')<p class="kb-error" role="alert">{{ $message }}</p>@enderror
            </form>
        @endcannot
    </div>
@endif
