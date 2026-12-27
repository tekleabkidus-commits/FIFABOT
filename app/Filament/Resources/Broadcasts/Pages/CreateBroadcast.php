<?php

namespace App\Filament\Resources\Broadcasts\Pages;

use App\Enums\BotLanguage;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Filament\Resources\Broadcasts\Schemas\BroadcastWizard;
use App\Filament\Resources\Broadcasts\Support\BroadcastFormState;
use App\Filament\Support\FormMedia;
use App\Services\Broadcasts\AudienceQuery;
use App\Services\Broadcasts\BroadcastLifecycle;
use App\Services\Broadcasts\NextOccurrenceCalculator;
use App\Services\SettingsService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Illuminate\Support\Carbon;

class CreateBroadcast extends CreateRecord
{
    use HasWizard;

    protected static string $resource = BroadcastResource::class;

    private array $wizardState = [];

    public function getSteps(): array
    {
        return BroadcastWizard::steps();
    }

    public function getTitle(): string
    {
        return 'New campaign';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(fn (): string => match ($this->data['timing_mode'] ?? 'draft') {
            'now' => 'Send now',
            'draft' => 'Save draft',
            default => 'Schedule',
        });
    }

    protected function getRedirectUrl(): string
    {
        return BroadcastResource::getUrl();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->wizardState = $data;

        return [
            'name' => $data['name'] ?? null, 'topic' => $data['topic'] ?? 'general', 'expires_at' => $data['expires_at'] ?? null, 'experiment' => $data['experiment'] ?? null,
            'type' => $data['type'],
            'status' => 'draft',
            'audience_filter' => BroadcastFormState::audienceFilter($data),
            'template_fields' => BroadcastFormState::templateFields($data),
            'created_by' => auth()->id(),
        ];
    }

    protected function afterCreate(): void
    {
        $state = $this->wizardState;
        $broadcast = $this->record;

        foreach ([BotLanguage::En] as $lang) {
            $text = $state['text_'.$lang->value] ?? null;
            $mediaPath = $state['media_'.$lang->value.'_upload'] ?? null;

            if (! filled($text) && ! filled($mediaPath)) {
                continue;
            }

            $broadcast->translations()->create([
                'lang' => $lang->value,
                'text' => $text,
                'media_file_id' => FormMedia::resolveMediaFileId($mediaPath, null),
            ]);
        }

        if (($state['type'] ?? null) === 'poll') {
            $broadcast->poll()->create([
                'question' => array_filter([
                    'en' => $state['poll_question_en'] ?? null,
                ], fn ($v) => filled($v)),
                'options' => [
                    'en' => array_values(array_filter(array_column($state['poll_options'] ?? [], 'en'), 'filled')),
                ],
                'is_anonymous' => (bool) ($state['poll_is_anonymous'] ?? true),
            ]);
        }

        foreach (($state['buttons_data'] ?? []) as $index => $row) {
            if (! filled($row['label']['en'] ?? null)) {
                continue;
            }

            $button = $broadcast->buttons()->create([
                'row' => (int) ($row['row'] ?? 0),
                'position' => $index,
                'kind' => $row['kind'] ?? 'url',
                'url' => ($row['kind'] ?? 'url') === 'url' ? ($row['url'] ?? null) : null,
            ]);

            foreach (['en'] as $lang) {
                if (filled($row['label'][$lang] ?? null)) {
                    $button->translations()->create(['lang' => $lang, 'label' => $row['label'][$lang]]);
                }
            }
        }

        $lifecycle = app(BroadcastLifecycle::class);

        if (($state['timing_mode'] ?? 'draft') === 'now' && app(AudienceQuery::class)->estimatedCount($broadcast->audience_filter) >= (int) app(SettingsService::class)->get('campaigns.approval_threshold', 1000)) {
            Notification::make()->title('Saved. An Owner needs to approve it')->body('Large campaigns are checked before they go out.')->warning()->send();

            return;
        }
        match ($state['timing_mode'] ?? 'draft') {
            'scheduled' => $lifecycle->schedule($broadcast, Carbon::parse($state['scheduled_at'])),
            'recurring' => $lifecycle->schedule(
                $broadcast,
                app(NextOccurrenceCalculator::class)->next(BroadcastFormState::recurrence($state), now()),
                BroadcastFormState::recurrence($state),
            ),
            'draft' => null,
            default => $lifecycle->start($broadcast),
        };

        if (in_array($state['timing_mode'] ?? 'draft', ['scheduled', 'recurring'], true)
            && app(AudienceQuery::class)->estimatedCount($broadcast->audience_filter) >= (int) app(SettingsService::class)->get('campaigns.approval_threshold', 1000)) {
            Notification::make()->title('Scheduled. An Owner needs to approve it')
                ->body('Large campaigns are checked before they go out.')
                ->warning()->send();
        }
    }
}
