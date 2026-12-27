<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Concerns\ManagesConversation;
use App\Filament\Resources\Users\UserResource;
use App\Models\Admin;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ContactPolicy;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ViewRecord;

class ViewUser extends ViewRecord
{
    use ManagesConversation;

    protected string $view = 'filament.resources.users.pages.view-user-chat';

    protected function conversationUser(): ?User
    {
        return $this->record;
    }

    public function getTitle(): string
    {
        return $this->record->first_name ?: 'Unnamed member';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getViewData(): array
    {
        $user = $this->record;

        return [
            'user' => $user,
            'messages' => $this->conversationMessages($user),
            'recentCampaigns' => $this->recentCampaigns($user),
            'facts' => [
                'Friends invited' => number_format($user->referrals()->count()),
                'Invited by' => $user->referredBy?->first_name ?: '—',
                'Looked after by' => $user->assigned_admin_id ? (Admin::find($user->assigned_admin_id)?->name ?? '—') : 'Anyone',
            ],
        ];
    }

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('manage_contact')->label('Edit')->icon('heroicon-o-adjustments-horizontal')
                ->visible(fn () => ! auth()->user()->isViewer())->fillForm(fn () => $this->record->toArray())
                ->schema([
                    Toggle::make('marketing_subscribed')->label('Gets promotions'),
                    Select::make('topics')->label('Interested in')->multiple()->options(['general' => 'General', 'matches' => 'Matches', 'offers' => 'Offers', 'news' => 'News']),
                    TextInput::make('daily_message_limit')->label('Most promotions per day')->numeric()->integer()->minValue(1)->maxValue(ContactPolicy::MAX_DAILY_LIMIT)->required(),
                    Select::make('support_status')->label('Chat')->options(['open' => 'Needs a reply', 'pending' => 'Waiting', 'closed' => 'Done'])->required(),
                    Select::make('assigned_admin_id')->label('Looked after by')->placeholder('Anyone')->options(fn () => Admin::pluck('name', 'id')),
                    Textarea::make('support_note')->label('Team note')->maxLength(4000),
                ])->action(function (array $data) {
                    abort_if(auth()->user()->isViewer(), 403);
                    $this->record->update($data);
                    app(AuditLogger::class)->log('contact.updated', $this->record, ['fields' => array_keys($data)]);
                }),
        ];
    }
}
