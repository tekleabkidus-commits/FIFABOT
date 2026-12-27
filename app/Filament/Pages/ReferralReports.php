<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasPeriod;
use App\Services\Rewards\RewardService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReferralReports extends Page
{
    private const LEADERS = 20;

    protected string $view = 'filament.pages.referral-reports';

    use HasPeriod;

    public static function canAccess(): bool
    {
        return auth()->user()?->isOwner() === true;
    }

    public function getTitle(): string
    {
        return 'Rewards';
    }

    public function getSubheading(): string
    {
        return 'People earn by inviting friends, and take it out as promo codes.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('export')->label('Export')->icon('heroicon-o-arrow-down-tray')->color('gray')->action(fn () => $this->export())];
    }

    protected function getViewData(): array
    {
        $rewards = app(RewardService::class);
        $daily = $this->daily()->get()->keyBy('day');
        $start = now()->timezone(config('app.display_timezone'))->subDays($this->period - 1);
        $series = [];

        for ($i = 0; $i < $this->period; $i++) {
            $day = $start->copy()->addDays($i)->toDateString();
            $series[$day] = (int) ($daily[$day]->referrals ?? 0);
        }

        return [
            'enabled' => $rewards->enabled(),
            'series' => $series,
            'periodEarned' => (int) $daily->sum('amount_cents'),
            'walletBalance' => (int) DB::table('referral_wallets')->sum('balance_cents'),
            'issued' => DB::table('reward_withdrawals')->count(),
            'redeemed' => (int) DB::table('reward_withdrawals')->sum('amount_cents'),
            'availableCodes' => DB::table('promo_codes')->where('status', 'available')->count(),
            'leaders' => DB::table('referral_rewards as r')
                ->join('users as u', 'u.id', '=', 'r.referrer_user_id')
                ->where('r.qualified_at', '>=', $this->since())
                ->groupBy('r.referrer_user_id', 'u.first_name', 'u.tg_chat_id')
                ->select('r.referrer_user_id', 'u.first_name', 'u.tg_chat_id')
                ->selectRaw('count(*) as qualified, sum(r.amount_cents) as earned_cents')
                ->orderByDesc('qualified')->limit(self::LEADERS)->get(),
        ];
    }

    public function export(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $rows = $this->daily()->get();

        return response()->streamDownload(function () use ($rows): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['Day (Addis)', 'Paid friends', 'Earned ETB']);

            foreach ($rows as $row) {
                fputcsv($stream, [$row->day, $row->referrals, number_format($row->amount_cents / 100, 2, '.', '')]);
            }

            fclose($stream);
        }, 'fifabot-referrals.csv');
    }

    /** Paid referrals per Addis day in the chosen period. */
    private function daily(): Builder
    {
        $day = "(qualified_at AT TIME ZONE 'UTC' AT TIME ZONE ?)::date";

        return DB::table('referral_rewards')->where('qualified_at', '>=', $this->since())
            ->selectRaw("{$day} as day, count(*) as referrals, sum(amount_cents) as amount_cents", [config('app.display_timezone')])
            ->groupBy('day')->orderBy('day');
    }

    private function since(): Carbon
    {
        return now()->timezone(config('app.display_timezone'))->subDays($this->period - 1)->startOfDay()->utc();
    }
}
