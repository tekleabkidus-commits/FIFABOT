<?php

namespace App\Filament\Resources\KeywordReplies\Pages;

use App\Filament\Resources\KeywordReplies\KeywordReplyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListKeywordReplies extends ListRecords
{
    protected static string $resource = KeywordReplyResource::class;

    public function getTitle(): string
    {
        return 'Auto replies';
    }

    public function getSubheading(): string
    {
        return 'Instant answers to common questions.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New auto reply'),
        ];
    }
}
