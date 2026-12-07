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
            && (self::staging() || (blank(config('ppi.intake.render_service')) && blank(config('ppi.intake.render_hostname'))))
            && (! self::staging() || ((self::stagingRecipients() !== [] || self::allowsAnyStagingEmail()) && isset(PpiGuardianResultDelivery::preferences()['email'])))
            && filled(config('ppi.intake.privacy_contact'))
            && filled(config('ppi.intake.privacy_acknowledgment'))
            && filled(config('ppi.intake.retention_notice'));
    }

    public static function stagingPrivacyNotice(): ?string
    {
        return self::staging()
            ? str_replace(
                '{{passing_score}}',
                (string) config('ppi.passing_score'),
                file_get_contents(base_path('Frontend/views/public/ppi-privacy-staging-v1.md')),
            )
            : null;
    }

    public static function privacyNoticeVersion(): string
    {
        $stagingNotice = self::stagingPrivacyNotice();

        if ($stagingNotice !== null) {
            return hash('sha256', $stagingNotice);
        }

        return hash('sha256', json_encode([
            config('ppi.intake.privacy_contact'),
            config('ppi.intake.privacy_acknowledgment'),
            config('ppi.intake.retention_notice'),
        ], JSON_THROW_ON_ERROR));
    }

    public static function staging(): bool
    {
        return in_array(config('ppi.intake.render_service'), ['rlc-staging', 'rlc-staging-wtnr', 'rlc-staging-i6sc'], true)
            || strtolower(trim((string) config('ppi.intake.render_hostname'))) === 'rlc-staging-i6sc.onrender.com';
    }

    public function allowsApplicant(?User $user): bool
    {
        return ! self::requiresStaffLogin() || $user?->canAccessStaff() === true;
    }

    public static function requiresStaffLogin(): bool
    {
        return self::staging() && config('ppi.intake.staging_guest_enabled') !== true;
    }

    public static function allowsAnyStagingEmail(): bool
    {
        return config('ppi.intake.staging_allow_any_email') === true;
    }

    public static function allowsStagingEmail(?string $email): bool
    {
        if (self::allowsAnyStagingEmail()) {
            return filter_var(trim((string) $email), FILTER_VALIDATE_EMAIL) !== false;
        }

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
