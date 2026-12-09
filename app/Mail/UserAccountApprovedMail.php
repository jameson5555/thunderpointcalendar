<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class UserAccountApprovedMail extends Mailable
{
    use Queueable;

    public function __construct(public readonly string $loginUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Thunderpoint account is approved');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.user-account-approved');
    }
}
