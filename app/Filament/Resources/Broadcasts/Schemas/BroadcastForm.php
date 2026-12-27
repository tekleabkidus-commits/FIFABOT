<?php

namespace App\Filament\Resources\Broadcasts\Schemas;

use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Edit schema for DRAFT/SCHEDULED broadcasts — the same fields as the wizard,
 * flattened into sections. Sending-related state is managed exclusively by
 * table/page lifecycle actions (BroadcastLifecycle), never edited directly.
 */
class BroadcastForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)->components([
                Section::make('Message')->schema(BroadcastWizard::messageStep()),
                Section::make('People')->schema(BroadcastWizard::audienceStep()),
                Section::make('Send')->schema(BroadcastWizard::timingStep()),
            ]);
    }
}
