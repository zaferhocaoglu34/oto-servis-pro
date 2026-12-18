<?php

namespace App\Modules\Provisioning\Mail;

use App\Modules\Platform\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Süper adminlere: bir işletmenin kurulumu tüm yeniden denemelere rağmen başarısız oldu.
 */
class ProvisioningFailedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Tenant $tenant, public string $stepLabel, public string $error, public string $detailUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Kurulum başarısız: {$this->tenant->code} {$this->tenant->display_name}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.provisioning-failed');
    }
}
