<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Ang matching key ng child details — para mahanap ang dating screening
 * kahit iba-iba ang formatting ng input.
 */
final class PpiChildFingerprint
{
    /** @param array<string, mixed> $child */
    public static function make(array $child): string
    {
        $parts = [];
        foreach (['child_first_name', 'child_middle_name', 'child_last_name', 'child_suffix'] as $field) {
            $parts[] = Str::of($child[$field] ?? '')->lower()->replaceMatches('/[^\pL\pM\pN]+/u', ' ')->squish()->toString();
        }
        $parts[] = $child['child_date_of_birth'];

        return hash_hmac('sha256', 'ppi-child:'.json_encode($parts, JSON_THROW_ON_ERROR), app('encrypter')->getKey());
    }
}
