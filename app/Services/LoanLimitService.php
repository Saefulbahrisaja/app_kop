<?php

namespace App\Services;

use App\Models\ModelLoanRule;

class LoanLimitService
{
    public function getLimitByMonths(int $months): array
    {
        $rule = ModelLoanRule::where('min_month', '<=', $months)
            ->where(function ($q) use ($months) {
                $q->whereNull('max_month')
                  ->orWhere('max_month', '>=', $months);
            })
            ->orderByDesc('min_month')
            ->first();

        if (!$rule) {
            // fallback aman
            return [
                'max_nominal' => 0,
                'max_tenor'   => 0,
            ];
        }

        return [
            'max_nominal' => (int) $rule->max_nominal,
            'max_tenor'   => (int) $rule->max_tenor,
        ];
    }

    /** Backward-compatible wrapper for callers still passing completed years. */
    public function getLimitByYears(int $years): array
    {
        return $this->getLimitByMonths($years * 12);
    }
}
