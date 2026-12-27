<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Filament\Resources\Pages\CreateRecord;

/** Create and edit pages: a plain title, no trail above it, and back to the list once saved. */
trait PlainFormPage
{
    public function getTitle(): string
    {
        return ($this instanceof CreateRecord ? 'New ' : 'Edit ').static::getResource()::getModelLabel();
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function canCreateAnother(): bool
    {
        return false;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl();
    }
}
