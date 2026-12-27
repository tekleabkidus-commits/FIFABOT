<?php

namespace App\Filament\Resources\KeywordReplies\Schemas;

use App\Enums\KeywordMatchType;
use App\Services\MediaFileService;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class KeywordReplyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)
            ->components([
                Section::make('When someone writes')
                    ->columns(2)
                    ->schema([
                        TagsInput::make('keywords')->label('Words')->placeholder('Type a word, press Enter')
                            ->required(fn (Get $get): bool => $get('match_type') !== KeywordMatchType::Any->value)
                            ->visible(fn (Get $get): bool => $get('match_type') !== KeywordMatchType::Any->value)
                            ->helperText('Capital letters do not matter.'),
                        Select::make('match_type')->label('How to match')
                            ->options([
                                KeywordMatchType::Exact->value => 'The whole message is one of the words',
                                KeywordMatchType::Contains->value => 'One of the words is somewhere in the message',
                                KeywordMatchType::Any->value => 'Any message no other rule answers',
                            ])
                            ->default(KeywordMatchType::Exact->value)
                            ->required()
                            ->live()
                            ->native(false),
                        TextInput::make('position')->label('Priority')
                            ->numeric()
                            ->default(0)
                            ->helperText('If two rules match, the lower number wins.'),
                        Toggle::make('is_active')->label('On')
                            ->default(true)
                            ->inline(false),
                    ]),
                Section::make('The bot answers')
                    ->schema([
                        Textarea::make('reply_text_en')
                            ->label('Reply')
                            ->rows(4)
                            ->required()
                            ->maxLength(4000),
                    ]),
                Section::make('Picture and buttons')
                    ->collapsed()
                    ->schema([
                        FileUpload::make('media_upload')
                            ->label('Picture or video')
                            ->disk(config('filesystems.default'))
                            ->directory('media')
                            ->acceptedFileTypes(MediaFileService::acceptedMimeTypes())
                            ->maxSize(50 * 1024)
                            ->helperText('Photo, GIF or MP4.'),
                        Repeater::make('buttons')
                            ->label('Buttons')
                            ->addActionLabel('Add button')
                            ->schema([
                                Hidden::make('kind')->default('url'),
                                TextInput::make('url')->label('Link')->url()->required(),
                                TextInput::make('label.en')->label('Name')->required()->maxLength(64),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->reorderable(),
                    ]),
            ]);
    }
}
