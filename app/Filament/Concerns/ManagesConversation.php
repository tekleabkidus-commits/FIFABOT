<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Models\TelegramMessage;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DirectMessages;
use App\Services\WorkspaceMetrics;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Shared conversation actions for the support inbox and the user profile.
 * The persisted transcript contains received messages and successfully sent
 * administrator replies. Pending replies remain in the durable outbox.
 */
trait ManagesConversation
{
    public string $reply = '';

    public int $messageLimit = 60;

    public string $noteDraft = '';

    public bool $editingNote = false;

    abstract protected function conversationUser(): ?User;

    /** @return Collection<int, TelegramMessage> */
    protected function conversationMessages(?User $user): Collection
    {
        if ($user === null) {
            return collect();
        }

        return $user->telegramMessages()
            ->with('admin')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->limit($this->messageLimit)
            ->get()
            ->reverse()
            ->values();
    }

    public function loadEarlierMessages(): void
    {
        $this->messageLimit = min(500, $this->messageLimit + 60);
    }

    /** The person's latest campaigns. */
    protected function recentCampaigns(?User $user): Collection
    {
        return $user === null ? collect() : DB::table('broadcast_recipients as r')
            ->join('broadcasts as b', 'b.id', '=', 'r.broadcast_id')
            ->where('r.user_id', $user->id)
            ->orderByDesc('r.id')
            ->limit(5)
            ->get(['b.name', 'r.status', 'r.sent_at', 'r.broadcast_id']);
    }

    public function startNote(): void
    {
        $this->noteDraft = $this->noteUser()->support_note ?? '';
        $this->editingNote = true;
    }

    public function saveNote(): void
    {
        $user = $this->noteUser();
        $this->validate(['noteDraft' => ['nullable', 'string', 'max:4000']]);
        $user->update(['support_note' => trim($this->noteDraft) ?: null]);
        app(AuditLogger::class)->log('support.note_updated', $user);
        $this->editingNote = false;
        Notification::make()->title('Note saved')->success()->send();
    }

    public function cancelNote(): void
    {
        $this->editingNote = false;
    }

    private function noteUser(): User
    {
        $user = $this->conversationUser();
        abort_unless($user !== null && ! auth()->user()->isViewer(), 403);

        return $user;
    }

    public function submitReply(): void
    {
        $user = $this->conversationUser();
        abort_unless($user !== null, 404);
        abort_unless(auth()->user()?->can('message', $user), 403);

        $this->validate([
            'reply' => ['required', 'string', 'max:4000'],
        ]);

        $text = trim($this->reply);

        if ($text === '') {
            $this->addError('reply', 'Enter a message before sending.');

            return;
        }

        if ($user->blocked_bot) {
            Notification::make()->title('This person has blocked the bot.')
                ->body('The message was not queued.')->warning()->send();

            return;
        }

        app(DirectMessages::class)->queue($user->id, auth()->id(), $text);

        app(AuditLogger::class)->log('direct_message.queued', $user, [
            'length' => mb_strlen($text),
        ]);

        $this->reset('reply');

        Notification::make()->title('Reply on its way')
            ->body('It appears in the chat once Telegram accepts it.')
            ->success()->send();
    }

    public function resolveSelectedConversation(): void
    {
        $user = $this->conversationUser();
        abort_unless($user !== null, 404);
        abort_unless(auth()->user()?->can('message', $user), 403);

        $user->update(['support_status' => 'closed']);
        app(AuditLogger::class)->log('support.resolved', $user);

        $this->refreshInboxBadge();

        Notification::make()->title('Marked as done')->success()->send();
    }

    public function reopenSelectedConversation(): void
    {
        $user = $this->conversationUser();
        abort_unless($user !== null, 404);
        abort_unless(auth()->user()?->can('message', $user), 403);

        $user->update(['support_status' => 'open']);
        app(AuditLogger::class)->log('support.reopened', $user);

        $this->refreshInboxBadge();

        Notification::make()->title('Conversation reopened')->success()->send();
    }

    private function refreshInboxBadge(): void
    {
        app(WorkspaceMetrics::class)->forgetOpenConversations();
        $this->dispatch('refresh-sidebar');
    }
}
