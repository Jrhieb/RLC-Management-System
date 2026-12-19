<?php

namespace Tests\Unit;

use App\Services\RetentionDueDate;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RetentionDueDateTest extends TestCase
{
    #[DataProvider('retentionPeriods')]
    public function test_due_date_uses_calendar_months(string $classification, string $date, string $expected): void
    {
        $due = (new RetentionDueDate)->calculate($classification, CarbonImmutable::parse($date));

        $this->assertSame($expected, $due?->toDateString());
    }

    public function test_active_enrollment_has_no_disposal_date(): void
    {
        $this->assertNull((new RetentionDueDate)->calculate('approved', null));
    }

    public static function retentionPeriods(): array
    {
        return [
            ['declined', '2026-08-31', '2027-02-28'],
            ['withdrawn', '2026-01-31', '2026-04-30'],
            ['incomplete', '2026-11-30', '2027-02-28'],
            ['approved', '2024-02-29', '2025-02-28'],
            ['audit_log', '2026-12-01', '2027-12-01'],
        ];
    }
}
