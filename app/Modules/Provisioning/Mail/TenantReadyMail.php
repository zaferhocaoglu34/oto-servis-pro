<?php

namespace App\Modules\Provisioning\Mail;

use App\Modules\Platform\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * İşletme hazır: hoş geldin e-postası. Sahibinin henüz parolası yoksa davet bağlantısı içerir.
 */
class TenantReadyMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public Tenant $tenant,
        public string $ownerName,
        public string $panelUrl,
        public ?string $invitationUrl,
        public int $invitationTtlHours,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->tenant->display_name} işletmeniz hazır");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.tenant-ready');
    }
}
