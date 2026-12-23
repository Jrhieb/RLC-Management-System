<?php

namespace App\Services;

use App\Models\Beneficiary;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Ang taga-generate ng Reference No. ng application — halimbawa, PH0437-0300.
 *
 * Para saan: sunod-sunod ang numero, at ang huling apat na digit ang nagiging beneficiary ID pag na-approve.
 */
class PpiApplicationReferenceGenerator
{
    public const PREFIX = 'PH0437';

    private const LAST_NUMBER = 9999;

    public function generate(): string
    {
        return DB::transaction(function (): string {
            $counter = DB::table('application_reference_counters')->where('prefix', self::PREFIX);
            $number = (int) $counter->lockForUpdate()->value('next_number');

            // Numbers that are already a beneficiary ID, archived records included, are skipped.
            while ($number <= self::LAST_NUMBER
                && Beneficiary::withTrashed()->where('beneficiary_id', sprintf('%04d', $number))->exists()) {
                $number++;
            }

            if ($number > self::LAST_NUMBER) {
                throw new RuntimeException('No four-digit application reference numbers are left.');
            }

            $counter->update(['next_number' => $number + 1]);

            return sprintf('%s-%04d', self::PREFIX, $number);
        });
    }

    /** The beneficiary ID for a numbered reference, or null for older reference formats. */
    public static function beneficiaryId(string $reference): ?string
    {
        return preg_match('/^'.self::PREFIX.'-(\d{4})$/', $reference, $matches) === 1 ? $matches[1] : null;
    }
}
