<?php

namespace App\Mail;

use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Ang Brevo delivery error — may flag kung safe ba i-retry.
 *
 * Para saan: iba ang handling kapag certain failure vs uncertain delivery.
 */
class BrevoDeliveryException extends TransportException
{
    public function __construct(public readonly bool $safeToRetry)
    {
        parent::__construct('Brevo email delivery was not accepted.');
    }
}
