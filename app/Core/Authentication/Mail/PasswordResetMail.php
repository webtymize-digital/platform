<?php

namespace App\Core\Authentication\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordResetMail extends Mailable
{
    public function __construct(
        public string $organizationName,
        public string $userName,
        public string $url,
        public int $expiresInMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->organizationName.': şifre sıfırlama');
    }

    public function content(): Content
    {
        return new Content(view: 'core.mail.password-reset');
    }
}
