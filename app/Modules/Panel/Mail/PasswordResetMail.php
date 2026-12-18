<?php

namespace App\Modules\Panel\Mail;

use App\Modules\Platform\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * İşletme paneli parola sıfırlama bağlantısı (işletmenin kendi adresinde).
 */
class PasswordResetMail extends Mailable
{
    use Queueable;

    public function __construct(
        public Tenant $tenant,
        public string $name,
        public string $url,
        public int $expiresMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->tenant->display_name}: parola sıfırlama");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.panel-password-reset');
    }
}
