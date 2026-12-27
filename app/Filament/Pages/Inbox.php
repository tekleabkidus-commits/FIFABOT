<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\MessageDirection;
use App\Filament\Concerns\ManagesConversation;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class Inbox extends Page
{
    use ManagesConversation;

    private const PAGE = 60;

    private const MAX_PEOPLE = 500;

    protected string $view = 'filament.pages.inbox';

    public ?int $selectedUserId = null;

    public string $search = '';

    public string $statusFilter = 'active';

    public bool $showDetails = false;

    public int $conversationLimit = self::PAGE;

    public function getHeading(): string
    {
        return ''; // The conversation list carries the page title.
    }

    public function filterBy(string $status): void
    {
        abort_unless(in_array($status, ['active', 'closed', 'all'], true), 422);
        $this->statusFilter = $status;
        $this->conversationLimit = self::PAGE;
    }

    public function selectConversation(int $userId): void
    {
        $user = User::findOrFail($userId);
        abort_unless(auth()->user()?->can('view', $user), 403);

        $this->selectedUserId = $user->id;
        $this->reset('reply', 'messageLimit', 'noteDraft', 'editingNote');
        $this->resetErrorBag();
    }

    public function backToList(): void
    {
        $this->selectedUserId = null;
        $this->showDetails = false;
    }

    public function toggleDetails(): void
    {
        $this->showDetails = ! $this->showDetails;
    }

    public function showMoreConversations(): void
    {
        $this->conversationLimit = min(self::MAX_PEOPLE, $this->conversationLimit + self::PAGE);
    }

    public function useQuickReply(string $category): void
    {
        $user = $this->conversationUser();
        abort_unless($user && auth()->user()?->can('message', $user), 403);

        $this->reply = match ($category) {
            'payment' => 'Thanks for reaching out. Could you please share the payment method, transaction reference and the approximate time? We will look into it.',
            'bonus' => 'I can help with your bonus question. Could you tell me which promotion you are asking about?',
            'account' => 'I can help with your account. Could you describe the issue? Please do not share passwords or verification codes.',
            'withdrawal' => 'I can check your withdrawal question. Which withdrawal method did you use, and approximately when did you submit the request?',
            default => abort(422),
        };
    }

    protected function conversationUser(): ?User
    {
        return $this->selectedUserId === null ? null : User::find($this->selectedUserId);
    }

    protected function getViewData(): array
    {
        $people = $this->people();
        $user = $this->conversationUser();

        return [
            'people' => $people,
            'awaitingReply' => $this->awaitingReply($people->pluck('id')->all()),
            'selectedUser' => $user,
            'messages' => $this->conversationMessages($user),
            'recentCampaigns' => $this->recentCampaigns($user),
        ];
    }

    /** @return Collection<int, User> */
    private function people(): Collection
    {
        // A search looks at everyone; the status tabs only sort the queue.
        $searching = trim($this->search) !== '';

        return User::query()
            ->with(['telegramMessages' => fn ($q) => $q->orderByDesc('sent_at')->orderByDesc('id')->limit(1)])
            ->when($searching, fn ($q) => $q->matching($this->search))
            ->when(! $searching && $this->statusFilter === 'active', fn ($q) => $q->whereIn('support_status', ['open', 'pending']))
            ->when(! $searching && $this->statusFilter === 'closed', fn ($q) => $q->where('support_status', 'closed'))
            ->when(! $searching && $this->statusFilter !== 'active', fn ($q) => $q->whereHas('telegramMessages'))
            ->orderByDesc('last_active_at')->orderByDesc('id')
            ->limit($this->conversationLimit)
            ->get();
    }

    /**
     * Messages since our last answer, per person.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function awaitingReply(array $ids): array
    {
        $lastReply = DB::table('telegram_messages')
            ->whereIn('user_id', $ids)
            ->where('direction', MessageDirection::AdminOutbound->value)
            ->select('user_id')
            ->selectRaw('max(sent_at) as latest_reply')
            ->groupBy('user_id');

        return DB::table('telegram_messages as inbound')
            ->leftJoinSub($lastReply, 'last_reply', 'last_reply.user_id', '=', 'inbound.user_id')
            ->whereIn('inbound.user_id', $ids)
            ->where('inbound.direction', MessageDirection::Inbound->value)
            ->where(fn ($q) => $q->whereNull('last_reply.latest_reply')
                ->orWhereColumn('inbound.sent_at', '>', 'last_reply.latest_reply'))
            ->selectRaw('inbound.user_id, count(*) as total')
            ->groupBy('inbound.user_id')
            ->pluck('total', 'user_id')
            ->all();
    }
}
