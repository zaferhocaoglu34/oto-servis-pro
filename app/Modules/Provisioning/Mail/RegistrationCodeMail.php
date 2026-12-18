<?php

namespace App\Modules\Provisioning\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Self-service kayıtta e-posta doğrulama kodu.
 */
class RegistrationCodeMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public string $code, public int $ttlMinutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Doğrulama kodunuz: {$this->code}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.registration-code');
    }
}
