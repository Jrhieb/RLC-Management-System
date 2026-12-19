<?php

namespace App\Jobs;

use App\Services\EmailRegistrationService;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Nililipat nito sa queue ang pagpapadala ng verification email para tuloy ang registration request habang ginagawa ang delivery.
 */
class SendRegistrationVerification implements ShouldQueueAfterCommit
{
    use Queueable;

    // A transport failure may follow SMTP acceptance. Require a new request
    // rather than automatically resending the same bearer link.
    public int $tries = 1;

    public function __construct(
        public int $registrationRequestId,
        public string $tokenHash,
        public string $encryptedToken,
    ) {}

    public function handle(EmailRegistrationService $registration): void
    {
        $registration->deliverLink($this->registrationRequestId, $this->tokenHash, $this->encryptedToken);
    }
}
