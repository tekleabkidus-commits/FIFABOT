<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Support\FormMedia;
use App\Models\MediaFile;
use App\Policies\SettingPolicy;
use App\Services\AuditLogger;
use App\Services\Bot\BotMessageCatalog;
use App\Services\Bot\BotMessageService;
use App\Services\Bot\TokenRenderer;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;

class BotMessages extends Page
{
    protected string $view = 'filament.pages.bot-messages';

    public string $selectedKey = 'welcome';

    /** @var array<string,mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->check() && ! auth()->user()->isViewer();
    }

    /** Marketers write the welcome; everything else is the Owner's (SettingPolicy). */
    private static function canEdit(string $key): bool
    {
        return (new SettingPolicy)->updateKey(auth()->user(), $key === 'welcome' ? 'welcome.message' : 'bot.messages.'.$key);
    }

    public function getTitle(): string
    {
        return 'Bot messages';
    }

    public function getSubheading(): string
    {
        return 'What the bot says. Changes apply to the next reply.';
    }

    public function mount(): void
    {
        $this->loadMessage();
    }

    public function selectMessage(string $key): void
    {
        abort_unless(BotMessageCatalog::get($key) !== null, 404);
        abort_unless(self::canEdit($key), 403);

        $this->selectedKey = $key;
        $this->loadMessage();
    }

    private function loadMessage(): void
    {
        $content = app(BotMessageService::class)->content($this->selectedKey);
        $media = $content['media_file_id'] === null
            ? null : MediaFile::query()->find($content['media_file_id']);

        $this->form->fill([
            'text' => $content['text'],
            'media_upload' => $media?->path,
            'enabled' => $content['enabled'],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Textarea::make('text')->label('Message')->autosize()->rows(7)->live(debounce: 400)->required()->maxLength(4096),
            FileUpload::make('media_upload')
                ->label('Picture (optional)')
                ->image()
                ->imagePreviewHeight('140')
                ->disk(config('filesystems.default'))
                ->directory('media/bot-messages')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(6 * 1024),
            Toggle::make('enabled')
                ->label('Send this message')
                ->helperText('Goes out right after the welcome.')
                ->visible(fn (): bool => (bool) (BotMessageCatalog::get($this->selectedKey)['optional'] ?? false)),
        ]);
    }

    public function save(): void
    {
        abort_unless(self::canEdit($this->selectedKey), 403);
        $row = BotMessageCatalog::get($this->selectedKey);
        abort_unless($row !== null, 404);

        $state = $this->form->getState();
        $text = trim((string) ($state['text'] ?? ''));

        if ($text === '' || mb_strlen($text) > 4096) {
            $this->addError('data.text', 'Message text must contain 1–4096 characters.');

            return;
        }

        // Preserve required links and codes when administrators revise wording.
        $requiredTokens = match ($this->selectedKey) {
            'referral_link', 'referral_promo' => ['referral_link'],
            'withdrawal_issued', 'history_entry' => ['code'],
            default => [],
        };
        foreach ($requiredTokens as $token) {
            if (! str_contains($text, '{'.$token.'}')) {
                $this->addError('data.text', 'Keep {'.$token.'} in the text, or people will not receive it.');

                return;
            }
        }

        $current = app(BotMessageService::class)->content($this->selectedKey);
        $currentMedia = $current['media_file_id'] !== null
            ? MediaFile::query()->find($current['media_file_id']) : null;
        $newMedia = filled($state['media_upload'] ?? null)
            ? FormMedia::resolveMediaFileId($state['media_upload'], $currentMedia)
            : null;

        app(BotMessageService::class)->set($this->selectedKey, [
            'text' => $text,
            'media_file_id' => $newMedia,
            'enabled' => (bool) ($state['enabled'] ?? false),
        ]);

        app(AuditLogger::class)->log('bot.message.updated', null, [
            'message_key' => $this->selectedKey,
            'image_attached' => $newMedia !== null,
            'enabled' => ($row['optional'] ?? false) ? (bool) ($state['enabled'] ?? false) : true,
        ]);

        $this->loadMessage();
        Notification::make()->title('Message saved')->success()->send();
    }

    public function resetEditor(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->loadMessage();
    }

    /** Sample values only; no live customer data or promo codes in previews. */
    protected function getViewData(): array
    {
        $current = BotMessageCatalog::get($this->selectedKey) ?? BotMessageCatalog::get('welcome');
        $previewText = (string) ($this->data['text'] ?? '');
        $sample = [
            'first_name' => 'Abel',
            'referral_link' => 'https://t.me/example_bot?start=ref_123',
            'reward_amount' => '2',
            'brand' => 'FIFA Bot',
            'referrals' => '12',
            'qualified' => '10',
            'balance' => '20.00',
            'earned' => '40.00',
            'redeemed' => '20.00',
            'withdrawals' => '1',
            'status_note' => '',
            'code' => 'EXAMPLE-NOT-A-REAL-CODE',
            'amount' => '50',
            'count' => '1',
            'entries' => 'Sample transaction',
            'id' => '123',
            'status' => 'issued',
            'date' => '2026-11-13 12:00',
            'section' => 'Sport',
        ];
        $rendered = app(TokenRenderer::class)->render($previewText, $sample);
        $content = app(BotMessageService::class)->content($this->selectedKey);

        return [
            'groups' => array_filter(array_map(
                fn (array $messages): array => array_filter($messages, fn (string $key): bool => self::canEdit($key), ARRAY_FILTER_USE_KEY),
                BotMessageCatalog::groups(),
            )),
            'selectedMessage' => $current,
            'previewText' => $rendered,
            'previewImage' => $this->previewImage($content['media_file_id']),
        ];
    }

    private function previewImage(?int $mediaId): ?string
    {
        $path = $mediaId === null ? null : MediaFile::query()->find($mediaId)?->path;

        return $path === null ? null : FormMedia::previewUrl($path);
    }
}
