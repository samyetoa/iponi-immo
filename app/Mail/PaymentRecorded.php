<?php

namespace App\Mail;

use App\Models\Receipt;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Envelope;
use App\Services\ReceiptPdf;

/** Email about a recorded payment: one version confirms it to the tenant, the other tells an administrator. */
class PaymentRecorded extends Mailable
{
    public function __construct(public Receipt $receipt, public bool $forAdmin, public int $totalOwed = 0, public ?string $recordedBy = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->forAdmin
            ? __('Payment recorded: :tenant, :amount FCFA', ['tenant' => $this->receipt->tenant_business_name, 'amount' => number_format($this->receipt->amount_paid, 0, ',', ' ')])
            : __('Your payment was received - receipt :receipt', ['receipt' => $this->receipt->receipt_number]));
    }

    public function content(): Content
    {
        return new Content(view: $this->forAdmin ? 'emails.payment-recorded' : 'emails.payment-tenant');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        // The PDF goes to the tenant only: the administrator notice is text.
        if ($this->forAdmin) {
            return [];
        }

        return [
            Attachment::fromData(fn () => app(ReceiptPdf::class)->render([$this->receipt->loadMissing('issuer')]), $this->receipt->receipt_number.'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
