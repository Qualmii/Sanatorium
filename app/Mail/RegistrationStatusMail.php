<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RegistrationStatusMail extends Mailable
{
    public function __construct(
        public string $name,
        public bool $rejected = false,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->rejected
                ? 'Рассмотрение заявки на регистрацию'
                : 'Заявка на регистрацию принята',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.registration-status',
            with: [
                'name' => $this->name,
                'rejected' => $this->rejected,
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
