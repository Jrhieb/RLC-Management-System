<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class RetentionDueDate
{
    public function calculate(string $classification, ?CarbonImmutable $lifecycleDate): ?CarbonImmutable
    {
        $months = match ($classification) {
            'declined' => 6,
            'withdrawn', 'incomplete' => 3,
            'approved', 'audit_log' => 12,
        };

        return $lifecycleDate?->addMonthsNoOverflow($months);
    }
}
