<?php

namespace App\Mail;

use App\Domain\Invoice\InvoiceService;
use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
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
        $fromAddress = trim((string) config('mail.from.address'), " \t\n\r\0\x0B\"'");
        $fromName = trim((string) config('mail.from.name', '774 HUB'), " \t\n\r\0\x0B\"'");
        if ($fromName === '' || str_contains($fromName, '${')) {
            $fromName = '774 HUB';
        }

        $validReplyTo = ($fromAddress !== '' && filter_var($fromAddress, FILTER_VALIDATE_EMAIL))
            ? [new Address($fromAddress, $fromName)]
            : [];

        return new Envelope(
            subject: "Invoice Digital {$this->invoice->invoice_number} — 774 HUB",
            replyTo: $validReplyTo,
        );
    }

    public function content(): Content
    {
        $order = $this->invoice->order;
        $snapshot = is_array($this->invoice->snapshot) ? $this->invoice->snapshot : [];
        $invoiceUrl = $order ? $this->publicInvoiceUrl($order->public_token) : null;

        return new Content(
            view: 'emails.invoice-digital',
            text: 'emails.invoice-digital-text',
            with: [
                'invoice' => $this->invoice,
                'order' => $order,
                'snapshot' => $snapshot,
                'invoiceUrl' => $invoiceUrl,
            ],
        );
    }

    protected function publicInvoiceUrl(string $publicToken): ?string
    {
        $url = route('order.invoice.show', ['public_token' => $publicToken]);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (
            $host === ''
            || in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.local')
        ) {
            return null;
        }

        return $url;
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
