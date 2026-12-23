<?php

namespace App\Services;

use Carbon\Carbon;

class MembershipTenureService
{
    /** Return completed membership months, treating month-end dates consistently. */
    public function completedMonths(?string $joinedAt, ?Carbon $asOf = null): int
    {
        if (!$joinedAt) {
            return 0;
        }

        $joined = Carbon::parse($joinedAt)->startOfDay();
        $today = ($asOf ?? Carbon::today())->copy()->startOfDay();

        if ($joined->gt($today)) {
            return 0;
        }

        $months = (($today->year - $joined->year) * 12)
            + $today->month
            - $joined->month;

        // AddMonthsNoOverflow makes dates such as Jan 31 -> Feb 28 a full month.
        if ($joined->copy()->addMonthsNoOverflow($months)->gt($today)) {
            $months--;
        }

        return max(0, $months);
    }
}
