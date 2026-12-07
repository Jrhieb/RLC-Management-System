<?php

namespace App\Support;

/**
 * Ang scoring snapshot — total score at bawat answer contribution.
 */
final readonly class PpiScoreResult
{
    /** @param list<PpiScoredAnswer> $answers */
    public function __construct(
        public int $score,
        public array $answers,
    ) {}
}
