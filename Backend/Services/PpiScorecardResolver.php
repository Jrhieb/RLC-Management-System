<?php

namespace App\Services;

use App\Models\PpiScorecard;
use App\Models\User;

/**
 * Ang taga-resolve ng active PPI scorecard — isang source of truth para sa form at scoring.
 *
 * Paano: cached sa instance; 'yung intake gate, dito rin chine-check bago payagan ang submission.
 */
class PpiScorecardResolver
{
    private ?PpiScorecard $active = null;

    private bool $resolved = false;

    public function intakeConfigured(): bool
    {
        return config('ppi.intake.enabled') === true
            && (blank(config('ppi.intake.render_service')) || self::staging())
            && (! self::staging() || (self::stagingRecipients() !== [] && isset(PpiGuardianResultDelivery::preferences()['email'])))
            && filled(config('ppi.intake.privacy_contact'))
            && filled(config('ppi.intake.privacy_acknowledgment'))
            && filled(config('ppi.intake.retention_notice'));
    }

    public static function staging(): bool
    {
        return in_array(config('ppi.intake.render_service'), ['rlc-staging', 'rlc-staging-wtnr'], true);
    }

    public function allowsApplicant(?User $user): bool
    {
        return ! self::staging() || $user?->canAccessStaff() === true;
    }

    public static function allowsStagingEmail(?string $email): bool
    {
        return in_array(strtolower(trim($email ?? '')), self::stagingRecipients(), true);
    }

    /** @return list<string> */
    private static function stagingRecipients(): array
    {
        $emails = array_map(fn (string $email): string => strtolower(trim($email)), config('ppi.intake.staging_recipients', []));

        return array_values(array_filter($emails, fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false));
    }

    public function readyScorecard(?PpiScorecard $scorecard): bool
    {
        return $scorecard !== null
            && $scorecard->country === 'PH'
            && $scorecard->version === config('ppi.scorecard.version')
            && $scorecard->questions->count() === (int) config('ppi.scorecard.required_questions')
            && $scorecard->questions->every(fn ($question): bool => $question->options->count() >= 2);
    }

    public function active(): ?PpiScorecard
    {
        if ($this->resolved) {
            return $this->active;
        }

        $this->resolved = true;
        $this->active = PpiScorecard::query()
            ->active()
            ->with(['questions', 'questions.options'])
            ->latest('effective_from')
            ->latest('id')
            ->first();

        return $this->active;
    }

    public function forget(): void
    {
        $this->active = null;
        $this->resolved = false;
    }
}
