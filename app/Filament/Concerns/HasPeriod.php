<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Livewire\Attributes\Locked;

/** A 7/30/90-day switch for pages that show numbers over time. */
trait HasPeriod
{
    #[Locked]
    public int $period = 30;

    public function setPeriod(int $days): void
    {
        abort_unless(in_array($days, [7, 30, 90], true), 422);
        $this->period = $days;
    }
}
