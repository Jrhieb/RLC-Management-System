<?php

namespace App\Support;

/**
 * Isang scored answer — question, option, at points.
 */
final readonly class PpiScoredAnswer
{
    public function __construct(
        public int $questionId,
        public int $optionId,
        public int $points,
    ) {}
}
