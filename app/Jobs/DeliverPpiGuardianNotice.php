<?php

namespace App\Jobs;

use App\Services\PpiGuardianResultDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Ang queued job para sa guardian notice delivery — ID lang ang dala, hindi ang message.
 *
 * Para saan: fresh record ang babasahin ng service kapag tumakbo na, kaya safe ang retries.
 */
class DeliverPpiGuardianNotice implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $noticeId)
    {
        $this->onConnection(config('ppi.notice_queue_connection'));
    }

    public function handle(PpiGuardianResultDelivery $delivery): void
    {
        $delivery->deliver($this->noticeId);
    }
}
