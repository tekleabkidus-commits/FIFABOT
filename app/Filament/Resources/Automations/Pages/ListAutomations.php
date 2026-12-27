<?php

declare(strict_types=1);

namespace App\Filament\Resources\Automations\Pages;

use App\Filament\Resources\Automations\AutomationResource;
use App\Models\Automation;
use App\Services\AuditLogger;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListAutomations extends ListRecords
{
    protected static string $resource = AutomationResource::class;

    protected string $view = 'filament.resources.automations.pages.list-automations';

    public function getSubheading(): string
    {
        return 'Messages that send themselves.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New automation')];
    }

    /** Pausing keeps everyone's place; starting again continues from there. */
    public function toggleAutomation(int $id): void
    {
        $automation = Automation::query()->findOrFail($id);
        abort_unless(auth()->user()->can('update', $automation), 403);

        $automation->update(['is_active' => ! $automation->is_active]);
        app(AuditLogger::class)->log($automation->is_active ? 'automation.resumed' : 'automation.paused', $automation);

        Notification::make()->title($automation->is_active ? 'Automation is running' : 'Automation paused')->success()->send();
    }

    protected function getViewData(): array
    {
        return [
            'automations' => Automation::query()->with(['steps.translations'])->withCount('userStates')
                ->orderByDesc('is_active')->latest()->get(),
        ];
    }
}
