<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Envelope;
use Closure;

/** A plain-text style email to a tenant about an invoice or a reminder: the view and its data decide the wording. */
class BillingEmail extends Mailable
{
    /** @param  array<string, mixed>  $data */
    public function __construct(private readonly string $mailSubject, private readonly string $mailView, public array $data, private readonly ?Closure $pdf = null, private readonly string $pdfName = 'document.pdf') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(view: $this->mailView);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return $this->pdf ? [Attachment::fromData($this->pdf, $this->pdfName)->withMime('application/pdf')] : [];
    }
}
