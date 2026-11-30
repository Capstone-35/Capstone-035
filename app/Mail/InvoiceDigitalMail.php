<?php

namespace App\Mail;

use App\Domain\Invoice\InvoiceService;
use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoiceDigitalMail extends Mailable
{
    use Queueable, SerializesModels;

    public Invoice $invoice;

    public function __construct(Invoice $invoice)
    {
        $this->invoice = $invoice->loadMissing([
            'order.items',
            'order.table',
            'order.promotion',
            'order.rewardRedemption.reward',
            'order.paidPayment',
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Invoice Digital {$this->invoice->invoice_number} — 774 HUB",
        );
    }

    public function content(): Content
    {
        $order = $this->invoice->order;
        $snapshot = is_array($this->invoice->snapshot) ? $this->invoice->snapshot : [];

        return new Content(
            view: 'emails.invoice-digital',
            with: [
                'invoice' => $this->invoice,
                'order' => $order,
                'snapshot' => $snapshot,
                'invoiceUrl' => $order ? route('order.invoice.show', ['public_token' => $order->public_token]) : null,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if (! $this->invoice->order) {
            return [];
        }

        return [
            Attachment::fromData(
                fn () => app(InvoiceService::class)->renderPdfBinary($this->invoice),
                "{$this->invoice->invoice_number}.pdf"
            )->withMime('application/pdf'),
        ];
    }
}
