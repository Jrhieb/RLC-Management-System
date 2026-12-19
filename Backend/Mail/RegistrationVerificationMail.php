<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Ang verification email — code at link, may expiry minutes.
 *
 * Para saan: isang email lang, pero may fallback link kung hindi ma-type ang code.
 */
class RegistrationVerificationMail extends Mailable
{
    public function __construct(protected string $verificationUrl, protected int $expiresInMinutes, protected ?string $verificationCode = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Verify your email to register');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.registration-verification', with: [
            'verificationUrl' => $this->verificationUrl,
            'expiresInMinutes' => $this->expiresInMinutes,
            'verificationCode' => $this->verificationCode,
        ]);
    }
}
