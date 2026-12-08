<?php

namespace Overlook\Foundation\Site\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Overlook\Foundation\Site\SiteContent;

/** The visitor's confirmation, so they learn their request arrived. */
class EstimateReceived extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{name: string, email: string, phone: string, city: ?string, service: string, message: string, texts_ok: bool}  $details
     */
    public function __construct(public array $details) {}

    public function envelope(): Envelope
    {
        $business = (string) app(SiteContent::class)->get('business.name');

        return new Envelope(subject: "We got your request — {$business}");
    }

    public function content(): Content
    {
        $site = app(SiteContent::class);

        return new Content(
            markdown: 'foundation::mail.estimate-received',
            with: [
                'details' => $this->details,
                'business' => $site->get('business.name'),
                'phone' => $site->get('business.phone'),
            ],
        );
    }
}
