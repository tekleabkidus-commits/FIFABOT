<?php

declare(strict_types=1);

namespace App\Filament\Resources\Broadcasts\Schemas;

use App\Enums\BotLanguage;
use App\Filament\Resources\Broadcasts\Support\BroadcastFormState;
use App\Filament\Support\FormMedia;
use App\Models\AudienceSegment;
use App\Models\User;
use App\Services\Broadcasts\AudienceQuery;
use App\Services\Broadcasts\BroadcastRenderer;
use App\Services\Broadcasts\BroadcastTestSender;
use App\Services\Broadcasts\InvalidBroadcastTransition;
use App\Services\MediaFileService;
use App\Services\SettingsService;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\Arr;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The campaign form: write it, choose who gets it, choose when. The edit page
 * uses the same three parts. A live Telegram preview sits beside the message.
 */
class BroadcastWizard
{
    private const CONTENT_FIELDS = [
        'type', 'text_en', 'buttons_data', 'media_en_upload', 'tf_home_team', 'tf_away_team', 'tf_kickoff_at',
        'tf_odds_home', 'tf_odds_draw', 'tf_odds_away', 'tf_cta',
    ];

    private const AUDIENCE_FIELDS = [
        'segment_id', 'aud_user_ids', 'aud_joined_after', 'aud_joined_before', 'aud_active_last_days',
        'aud_inactive_days', 'aud_language', 'aud_source', 'aud_in_channel',
    ];

    /** @return array<Step> */
    public static function steps(): array
    {
        return [
            Step::make('Message')->schema(self::messageStep()),
            Step::make('People')->schema(self::audienceStep()),
            Step::make('Send')->schema([...self::timingStep(), ...self::reviewStep()]),
        ];
    }

    /** @return array<mixed> */
    public static function messageStep(): array
    {
        return [
            Grid::make(['default' => 1, 'lg' => 5])->schema([
                Group::make([...self::typeFields(), ...self::contentFields()])->columnSpan(['lg' => 3]),
                View::make('filament.partials.campaign-preview')
                    ->viewData(fn (Get $get): array => self::preview($get))
                    ->columnSpan(['lg' => 2]),
            ]),
        ];
    }

    /** @return array<mixed> */
    private static function typeFields(): array
    {
        return [
            TextInput::make('name')->label('Name')->placeholder('Saturday match reminder')->maxLength(200)->helperText('Only your team sees this.'),
            ToggleButtons::make('type')
                ->label('What are you sending?')
                ->options(fn () => array_filter([
                    'standard' => 'Message',
                    'match_card' => 'Match promo',
                    'poll' => (app(SettingsService::class)->get('features', [])['polls'] ?? true) ? 'Poll' : null,
                ]))
                ->icons(['standard' => 'heroicon-o-chat-bubble-bottom-center-text', 'match_card' => 'heroicon-o-trophy', 'poll' => 'heroicon-o-chart-bar'])
                ->inline()
                ->default('standard')
                ->required()
                ->live(),
        ];
    }

    /** @return array<mixed> */
    private static function contentFields(): array
    {
        $isMatch = fn (Get $get): bool => $get('type') === 'match_card';
        $isPoll = fn (Get $get): bool => $get('type') === 'poll';
        $isMessage = fn (Get $get): bool => $get('type') !== 'poll';

        return [
            Grid::make(2)->visible($isMatch)->schema([
                TextInput::make('tf_home_team')->label('Home team')->required($isMatch)->live(onBlur: true),
                TextInput::make('tf_away_team')->label('Away team')->required($isMatch)->live(onBlur: true),
                DateTimePicker::make('tf_kickoff_at')->label('Kick-off (Addis time)')->timezone(config('app.display_timezone'))->seconds(false)->required($isMatch)->live(onBlur: true)->columnSpanFull(),
                Grid::make(3)->columnSpanFull()->schema([
                    TextInput::make('tf_odds_home')->label('Odds: home')->live(onBlur: true),
                    TextInput::make('tf_odds_draw')->label('Odds: draw')->live(onBlur: true),
                    TextInput::make('tf_odds_away')->label('Odds: away')->live(onBlur: true),
                ]),
                TextInput::make('tf_cta')->label('Last line')->placeholder('Enter your verified FIFA Bot website URL')->live(onBlur: true)->columnSpanFull(),
            ]),
            TextInput::make('poll_question_en')->label('Question')->maxLength(300)->visible($isPoll)->required($isPoll)->live(onBlur: true),
            Repeater::make('poll_options')
                ->label('Answers')
                ->schema([TextInput::make('en')->hiddenLabel()->placeholder('Answer')->required()->maxLength(100)->live(onBlur: true)])
                ->visible($isPoll)->required($isPoll)
                ->minItems(2)->maxItems(10)->defaultItems(2)
                ->addActionLabel('Add answer'),
            Toggle::make('poll_is_anonymous')->label('Keep votes anonymous')->default(true)->visible($isPoll)->live(),
            Textarea::make('text_en')
                ->label('Message')
                ->autosize()->rows(6)
                ->live(debounce: 500)
                ->maxLength(4096)
                ->visible($isMessage)->required($isMessage)
                ->helperText('{first_name} becomes each person’s name. With a picture, keep it under 1,024 characters.'),
            FileUpload::make('media_en_upload')
                ->label('Picture or video (optional)')
                ->visible($isMessage)
                ->disk(config('filesystems.default'))
                ->directory('media')
                ->acceptedFileTypes(MediaFileService::acceptedMimeTypes())
                ->maxSize(50 * 1024),
            Repeater::make('buttons_data')
                ->label('Buttons (optional)')
                ->visible($isMessage)
                ->schema([
                    TextInput::make('label.en')->label('Name')->required()->maxLength(64)->live(onBlur: true),
                    Select::make('kind')->label('When tapped')->options(['url' => 'Open a link', 'callback' => 'Just count the tap'])->default('url')->required()->live()->native(false),
                    TextInput::make('url')->label('Link')->url()->placeholder('https://')
                        ->visible(fn (Get $get): bool => $get('kind') === 'url')
                        ->required(fn (Get $get): bool => $get('kind') === 'url'),
                    TextInput::make('row')->label('Line')->numeric()->integer()->minValue(0)->default(0)->live(onBlur: true)->helperText('Same number = side by side.'),
                ])
                ->columns(2)
                ->defaultItems(0)
                ->reorderable()
                ->addActionLabel('Add button'),
        ];
    }

    /** @return array<mixed> */
    public static function audienceStep(): array
    {
        return [
            Hidden::make('aud_user_ids'),
            Text::make(fn (Get $get): string => 'Limited to '.count((array) $get('aud_user_ids')).' chosen people.')
                ->visible(fn (Get $get): bool => is_array($get('aud_user_ids'))),
            Select::make('segment_id')->label('Saved audience')->placeholder('Everyone')
                ->options(fn () => AudienceSegment::query()->pluck('name', 'id'))->searchable()->live(),
            Section::make('Narrow it down')->collapsible()->collapsed()->columns(2)->schema([
                TextInput::make('aud_active_last_days')->label('Active in the last … days')->numeric()->minValue(1)->live(onBlur: true),
                TextInput::make('aud_inactive_days')->label('Quiet for at least … days')->numeric()->minValue(1)->live(onBlur: true),
                DatePicker::make('aud_joined_after')->label('Joined after')->live(),
                DatePicker::make('aud_joined_before')->label('Joined before')->live(),
                Select::make('aud_source')->label('Came from')
                    ->options(fn (): array => User::query()->whereNotNull('source')->distinct()->pluck('source', 'source')->all())
                    ->live()->native(false),
                Select::make('aud_in_channel')->label('Telegram channel')
                    ->options(['1' => 'In the channel', '0' => 'Not in the channel'])
                    ->live()->native(false),
            ]),
            View::make('filament.partials.campaign-reach')->viewData(fn (Get $get): array => self::reach($get)),
        ];
    }

    /** @return array<mixed> */
    public static function timingStep(): array
    {
        $isRecurring = fn (Get $get): bool => $get('timing_mode') === 'recurring';

        return [
            Radio::make('timing_mode')
                ->label('When should it go out?')
                ->options(['now' => 'Now', 'scheduled' => 'Later', 'recurring' => 'Again and again', 'draft' => 'Not yet'])
                ->descriptions([
                    'now' => 'Starts as soon as you finish.',
                    'scheduled' => 'Pick a day and time.',
                    'recurring' => 'Every day, week or month.',
                    'draft' => 'Keep it as a draft.',
                ])
                ->default('draft')
                ->required()
                ->live(),
            DateTimePicker::make('scheduled_at')
                ->label('Send at (Addis time)')
                ->timezone(config('app.display_timezone'))
                ->seconds(false)
                ->minDate(fn (): CarbonInterface => now())
                ->visible(fn (Get $get): bool => $get('timing_mode') === 'scheduled')
                ->required(fn (Get $get): bool => $get('timing_mode') === 'scheduled'),
            Grid::make(3)->visible($isRecurring)->schema([
                Select::make('rec_frequency')->label('Repeat')
                    ->options(['daily' => 'Every day', 'weekly' => 'Every week', 'monthly' => 'Every month'])
                    ->live()->required($isRecurring)->native(false),
                Select::make('rec_day')->label('On')
                    ->options([
                        'monday' => 'Monday', 'tuesday' => 'Tuesday', 'wednesday' => 'Wednesday',
                        'thursday' => 'Thursday', 'friday' => 'Friday', 'saturday' => 'Saturday', 'sunday' => 'Sunday',
                    ])
                    ->visible(fn (Get $get): bool => $get('rec_frequency') === 'weekly')
                    ->required(fn (Get $get): bool => $get('timing_mode') === 'recurring' && $get('rec_frequency') === 'weekly')
                    ->native(false),
                TextInput::make('rec_day_of_month')->label('Day of the month')
                    ->numeric()->minValue(1)->maxValue(31)
                    ->visible(fn (Get $get): bool => $get('rec_frequency') === 'monthly')
                    ->required(fn (Get $get): bool => $get('timing_mode') === 'recurring' && $get('rec_frequency') === 'monthly'),
                TimePicker::make('rec_time')->label('At (Addis time)')->seconds(false)->required($isRecurring),
            ]),
            Section::make('More options')->collapsible()->collapsed()->columns(2)->schema([
                Select::make('topic')->label('Topic')->options(['general' => 'General', 'matches' => 'Matches', 'offers' => 'Offers', 'news' => 'News'])->default('general')->native(false)
                    ->helperText('People who switched this topic off are skipped.'),
                DateTimePicker::make('expires_at')->label('Stop sending after')->timezone(config('app.display_timezone'))->seconds(false),
                Textarea::make('experiment.text_b.en')->label('A/B test: second version')->maxLength(4000)->helperText('Half of the people get this text instead.'),
                TextInput::make('experiment.holdout_percent')->label('Leave out (%)')->numeric()->minValue(0)->maxValue(50)->default(0)->helperText('These people get nothing, so you can compare.'),
            ]),
        ];
    }

    /** @return array<mixed> */
    private static function reviewStep(): array
    {
        return [
            View::make('filament.partials.campaign-reach')->viewData(fn (Get $get): array => self::reach($get)),
            Actions::make([
                Action::make('send_test')
                    ->label('Send me a test first')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('gray')
                    ->visible(fn (Get $get): bool => $get('type') !== 'poll')
                    ->action(function (Get $get): void {
                        $result = app(BroadcastTestSender::class)->send(BroadcastFormState::previewBroadcast(self::pick($get, self::CONTENT_FIELDS)));

                        Notification::make()
                            ->title($result['recipients'] === 0
                                ? 'Nobody is set to get tests yet'
                                : "Test sent to {$result['sent']} of {$result['recipients']}")
                            ->body($result['recipients'] === 0 ? 'An Owner can add Telegram IDs in Settings › Advanced.' : null)
                            ->status($result['recipients'] === 0 ? 'warning' : 'success')
                            ->send();
                    }),
            ]),
        ];
    }

    /** @return array{count: int, summary: string} */
    private static function reach(Get $get): array
    {
        $filter = BroadcastFormState::audienceFilter(self::pick($get, self::AUDIENCE_FIELDS));
        $audience = app(AudienceQuery::class);

        return ['count' => $audience->estimatedCount($filter), 'summary' => $audience->describe($filter)];
    }

    /** @return array<string, mixed> */
    private static function preview(Get $get): array
    {
        if ($get('type') === 'poll') {
            return ['poll' => [
                'question' => $get('poll_question_en'),
                'anonymous' => (bool) $get('poll_is_anonymous'),
                'options' => array_values(array_filter(Arr::flatten((array) $get('poll_options')), 'filled')),
            ]];
        }

        $state = self::pick($get, self::CONTENT_FIELDS);
        $image = BroadcastFormState::uploadedFile($state['media_en_upload']);

        try {
            // Files are shown by the browser; the renderer only needs the words.
            $message = app(BroadcastRenderer::class)->renderForLanguage(
                BroadcastFormState::previewBroadcast([...$state, 'media_en_upload' => null]),
                BotLanguage::En,
                new User(['first_name' => 'Abel', 'language' => 'en']),
            );
        } catch (InvalidBroadcastTransition) {
            return ['text' => $state['text_en']];
        }

        return [
            'text' => $message->text,
            'buttons' => $message->replyMarkup['inline_keyboard'] ?? [],
            'image' => match (true) {
                $image instanceof TemporaryUploadedFile => $image->isPreviewable() ? $image->temporaryUrl() : null,
                is_string($image) => FormMedia::previewUrl($image),
                default => null,
            },
        ];
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private static function pick(Get $get, array $fields): array
    {
        return array_combine($fields, array_map(fn (string $field): mixed => $get($field), $fields));
    }
}
