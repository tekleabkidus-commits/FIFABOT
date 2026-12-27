<?php

namespace App\Filament\Pages;

use App\Services\AuditLogger;
use App\Services\Rewards\PromoImportService;
use App\Services\Rewards\RewardService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PromoInventory extends Page
{
    use WithFileUploads;
    use WithPagination;

    protected string $view = 'filament.pages.promo-inventory';

    public $spreadsheet;

    public int $denomination = 50;

    public string $filter = 'all';

    public string $lastImport = '';

    public string $searchTerm = '';

    public function getTitle(): string
    {
        return 'Promo codes';
    }

    public function getSubheading(): string
    {
        return 'People swap their rewards for these. Each code is used once.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('template')->label('Excel template')->icon('heroicon-o-arrow-down-tray')->color('gray')->action(fn () => $this->template())];
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->isOwner() === true;
    }

    public function importPromoCodes(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate([
            'spreadsheet' => ['required', 'file', 'mimes:xlsx,csv,txt', 'extensions:xlsx,csv', 'max:10240'],
            'denomination' => ['required', 'integer', Rule::in(RewardService::DENOMINATIONS)],
        ]);
        $allowed = app(RewardService::class)->denominations();
        if (! in_array($this->denomination, $allowed, true)) {
            $this->addError('denomination', 'This amount is switched off in Rewards › Setup.');

            return;
        }
        try {
            $result = app(PromoImportService::class)->import($this->spreadsheet, $this->denomination, $allowed);
        } catch (\Throwable $e) {
            report($e);
            $message = $e->getMessage();
            $this->addError('spreadsheet', str_starts_with($message, 'Promo upload: ')
                ? substr($message, strlen('Promo upload: '))
                : 'Import failed. Verify the file is a valid XLSX or CSV and try again.');

            return;
        }

        app(AuditLogger::class)->log('rewards.codes.imported', null, [
            'batch' => $result['batch'], 'imported' => $result['imported'],
            'duplicates' => $result['duplicates'], 'invalid' => $result['invalid'],
        ]);
        $this->lastImport = "Added {$result['imported']} codes. Skipped {$result['duplicates']} duplicates and {$result['invalid']} invalid rows.";
        $this->reset('spreadsheet');
        if ($result['imported'] === 0) {
            Notification::make()
                ->title('No new codes found')
                ->body($this->lastImport.' Check the codes, and the amounts switched on in Rewards › Setup.')
                ->warning()
                ->send();

            return;
        }
        Notification::make()->title('Codes added')->body($this->lastImport)->success()->send();
    }

    public function setFilter(string $value): void
    {
        abort_unless(in_array($value, ['all', 'available', 'issued', 'disabled'], true), 422);
        $this->filter = $value;
        $this->resetPage();
    }

    public function searchInventory(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->searchTerm = mb_substr(trim($this->searchTerm), 0, 80);
        $this->resetPage();
    }

    public function setStatus(int $id, string $status): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(in_array($status, ['disabled', 'available'], true), 422);
        $original = $status === 'disabled' ? 'available' : 'disabled';
        $updated = DB::table('promo_codes')->where('id', $id)->where('status', $original)
            ->update(['status' => $status, 'updated_at' => now()]);
        if ($updated) {
            app(AuditLogger::class)->log('rewards.code.status_changed', null, ['code_id' => $id, 'to' => $status]);
            Notification::make()->title('Promo code updated')->success()->send();
        }
    }

    public function template(): BinaryFileResponse
    {
        abort_unless(static::canAccess(), 403);
        $path = tempnam(sys_get_temp_dir(), 'fifabot-promo-').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['code', 'amount']));
        $writer->addRow(Row::fromValues(['YOUR-UNUSED-PROMO-001', 50]));
        $writer->addRow(Row::fromValues(['YOUR-UNUSED-PROMO-002', 100]));
        $writer->addRow(Row::fromValues(['YOUR-UNUSED-PROMO-003', 500]));
        $writer->close();

        return response()->download($path, 'fifabot-promo-template.xlsx')->deleteFileAfterSend(true);
    }

    protected function getViewData(): array
    {
        $stock = DB::table('promo_codes')->select('denomination_cents', 'status')
            ->selectRaw('count(*) as count')->groupBy('denomination_cents', 'status')
            ->orderBy('denomination_cents')->get();
        $codes = DB::table('promo_codes as p')
            ->leftJoin('users as u', 'u.id', '=', 'p.issued_to_user_id')
            ->when($this->filter !== 'all', fn ($q) => $q->where('p.status', $this->filter))
            ->when(ctype_digit($this->searchTerm), function ($q) {
                $id = (int) $this->searchTerm;
                $q->where(fn ($q) => $q->where('p.id', $id)->orWhere('u.tg_chat_id', $id));
            })
            ->when($this->searchTerm !== '' && ! ctype_digit($this->searchTerm), fn ($q) => $q->whereRaw('1=0'))
            ->select('p.id', 'p.denomination_cents', 'p.status', 'p.import_batch_id', 'p.issued_at', 'p.created_at', 'u.tg_chat_id')
            ->orderByDesc('p.id')->paginate(25);
        $byStatus = $stock->groupBy('status')->map->sum('count');

        return [
            'codes' => $codes,
            'ready' => $stock->where('status', 'available')->pluck('count', 'denomination_cents'),
            'denominations' => app(RewardService::class)->denominations(),
            'issuedTotal' => (int) ($byStatus['issued'] ?? 0),
            'tz' => config('app.display_timezone'),
        ];
    }
}
