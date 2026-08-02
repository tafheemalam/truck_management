<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CompanyApprovedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $companyName,
        public readonly string $contactName,
        public readonly string $loginEmail,
        public readonly string $tempPassword,
        public readonly string $loginUrl,
        public readonly string $accountType, // 'trial' or 'active'
        public readonly bool   $usedOwnPassword = true,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Welcome to Cargo Booking — Your Account is Ready',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.company-approved',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
