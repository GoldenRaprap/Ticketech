<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OperationsReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $health) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ticketech Operations Report');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.operations-report');
    }
}
