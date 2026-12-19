<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * Ang dummy job para sa existing-email path — dispatch lang, walang send.
 *
 * Para saan: pareho ang public response kahit existing na ang email, kaya hindi ma-enumerate ang accounts.
 */
class SkipRegistrationVerification implements ShouldQueueAfterCommit
{
    public int $tries = 1;

    // Exercise dispatch without retaining recipient data or performing delivery.
    public function handle(): void {}
}
