<?php

namespace App\Modules\Core\Mail;

use App\Modules\Platform\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Personel daveti: işletme paneline katılma ve (yeni hesapta) parola belirleme bağlantısı.
 */
class StaffInvitationMail extends Mailable
{
    use Queueable;

    public function __construct(
        public Tenant $tenant,
        public string $name,
        public string $inviterName,
        public string $invitationUrl,
        public int $ttlHours,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->tenant->display_name} sizi panele davet etti");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.staff-invitation');
    }
}
