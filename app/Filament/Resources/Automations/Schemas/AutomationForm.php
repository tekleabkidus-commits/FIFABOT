<?php

namespace App\Filament\Resources\Automations\Schemas;

use App\Enums\AutomationTrigger;
use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class AutomationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)
            ->components([
                Section::make('When it starts')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Name')->placeholder('Welcome new members')->required()->maxLength(255),
                        Select::make('trigger')->label('Start when')
                            ->options([
                                AutomationTrigger::UserJoined->value => 'Someone joins the bot',
                                AutomationTrigger::Inactive->value => 'Someone has been quiet',
                            ])
                            ->required()
                            ->live()
                            ->helperText('Only people who do this from now on are included.')
                            ->native(false),
                        TextInput::make('trigger_config.inactive_days')
                            ->label('Quiet for (days)')
                            ->numeric()
                            ->minValue(1)
                            ->default(14)
                            ->visible(fn (Get $get): bool => $get('trigger') === AutomationTrigger::Inactive->value)
                            ->required(fn (Get $get): bool => $get('trigger') === AutomationTrigger::Inactive->value),
                        TextInput::make('cooldown_days')
                            ->label('Wait before repeating (days)')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->helperText('How long before the same person can get it again.')
                            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                                if ($get('trigger') === AutomationTrigger::Inactive->value && (int) $value < 1) {
                                    $fail('Wait at least 1 day, so quiet people are not messaged over and over.');
                                }
                            }),
                        Toggle::make('trigger_config.exit_on_conversion')->label('Stop when the person converts')->default(true),
                        Toggle::make('trigger_config.exit_on_activity')->label('Stop when the person comes back')->default(false),
                        Select::make('trigger_config.topic')->label('Topic')->options(['general' => 'General', 'matches' => 'Matches', 'offers' => 'Offers', 'news' => 'News'])->default('general')->placeholder('General'),
                        Toggle::make('is_active')
                            ->label('Running')
                            ->default(false)

                            ->helperText('You can pause any time. Everyone keeps their place.'),
                    ]),
                Repeater::make('steps_data')
                    ->label('Messages')
                    ->schema([
                        TextInput::make('delay_hours')
                            ->label('Wait (hours)')
                            ->numeric()
                            ->minValue(0)
                            ->required()
                            ->helperText('After the message before it. The first one counts from the start.'),
                        Textarea::make('text_en')
                            ->label('Message')
                            ->rows(3)
                            ->required(fn (Get $get): bool => blank($get('media_upload')))
                            ->maxLength(fn (Get $get): int => filled($get('media_upload')) ? 1024 : 4000)
                            ->helperText('With a picture, keep it under 1,024 characters.'),
                        FileUpload::make('media_upload')
                            ->label('Picture (optional)')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                            ->disk(config('filesystems.default'))
                            ->directory('media/automations')
                            ->maxSize(10 * 1024)
                            ->imagePreviewHeight('180')
                            ->live()
                            ->helperText('Up to 10 MB.'),
                        Repeater::make('buttons')
                            ->label('Buttons (optional)')
                            ->addActionLabel('Add button')
                            ->schema([
                                Hidden::make('kind')->default('url'),
                                TextInput::make('url')->label('Link')->url()->required(),
                                TextInput::make('label.en')->label('Name')->required()->maxLength(64),
                            ])
                            ->columns(2)
                            ->defaultItems(0),
                    ])
                    ->minItems(1)
                    ->reorderable()
                    ->addActionLabel('Add message')
                    // Decision 2: welcome drips must not send an instant second welcome.
                    ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                        if ($get('trigger') === AutomationTrigger::UserJoined->value
                            && (int) (($value[array_key_first($value ?? [])] ?? [])['delay_hours'] ?? 0) < 1) {
                            $fail('Wait at least 1 hour. New people already get the welcome message straight away.');
                        }
                    }),
            ]);
    }
}
