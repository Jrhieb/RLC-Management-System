<?php

namespace App\Services;

use App\Models\PpiHouseholdApplication;

/**
 * Ang taga-generate ng readable PPI reference — halimbawa, PPI-2026-XXXXXXXX.
 *
 * Para saan: madaling hanapin at i-follow up ang application; may retry kung may collision.
 */
class PpiApplicationReferenceGenerator
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function generate(): string
    {
        do {
            $reference = sprintf(
                'PPI-%s-%s',
                now()->timezone('Asia/Manila')->format('Y'),
                $this->randomSuffix(8),
            );
        } while (PpiHouseholdApplication::withTrashed()->where('reference', $reference)->exists());

        return $reference;
    }

    private function randomSuffix(int $length): string
    {
        $suffix = '';
        $max = strlen(self::ALPHABET) - 1;

        for ($index = 0; $index < $length; $index++) {
            $suffix .= self::ALPHABET[random_int(0, $max)];
        }

        return $suffix;
    }
}
