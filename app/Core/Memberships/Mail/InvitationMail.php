<?php

namespace App\Core\Memberships\Mail;

use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvitationMail extends Mailable
{
    public function __construct(
        public string $organizationName,
        public string $roleLabel,
        public string $url,
        public CarbonInterface $expiresAt,
        public ?string $productName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->productName
            ? $this->productName.'\'e davet edildiniz'
            : $this->organizationName.' çalışma alanına davet edildiniz');
    }

    public function content(): Content
    {
        return new Content(view: 'core.mail.invitation');
    }
}
