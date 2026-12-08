<?php

namespace Overlook\Foundation\Site\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The request, to the business, when the platform did not forward it. */
class EstimateRequest extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{name: string, email: string, phone: string, city: ?string, service: string, message: string, texts_ok: bool}  $details
     */
    public function __construct(public array $details) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Estimate request — {$this->details['service']}",
            replyTo: [new Address($this->details['email'], $this->details['name'])],
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'foundation::mail.estimate-request',
            with: ['details' => $this->details],
        );
    }
}
