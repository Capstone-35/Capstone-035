<?php

namespace App\Domain\Invoice\Drivers;

use App\Domain\Invoice\Contracts\InvoiceNotifier;
use App\Models\Invoice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class WhatsAppInvoiceNotifier implements InvoiceNotifier
{
    public function send(Invoice $invoice, string $recipient): string
    {
        if (blank($recipient)) {
            throw new RuntimeException('Nomor WhatsApp penerima tidak tersedia.');
        }

        $driver = strtolower(trim((string) config('services.whatsapp.driver', config('app.whatsapp_driver', 'mock'))));

        if ($driver === 'mock' && str_contains(strtolower($recipient), '0000')) {
            throw new RuntimeException('Simulasi kegagalan pengiriman WhatsApp API.');
        }

        $targetPhone = $this->normalizePhone($recipient);
        $message = $this->formatBubbleChatMessage($invoice);

        if ($driver === 'fonnte') {
            return $this->sendViaFonnte($invoice, $targetPhone, $message);
        }

        $msgId = 'WA-MOCK-'.strtoupper(Str::random(10));
        try {
            Log::channel('invoices')->info('Invoice Bubble Chat sent via WhatsApp SIMULASI adapter', [
                'invoice_number' => $invoice->invoice_number,
                'sender' => config('services.whatsapp.sender', '083128848371'),
                'recipient' => $targetPhone,
                'message_id' => $msgId,
                'bubble_chat' => $message,
            ]);
        } catch (\Throwable) {
            // Never fail a successfully sent WhatsApp message due to log stream issues
        }

        return $msgId;
    }

    protected function sendViaFonnte(Invoice $invoice, string $targetPhone, string $message): string
    {
        $token = trim((string) config('services.whatsapp.token', ''));
        if ($token === '') {
            throw new RuntimeException('Token API Fonnte (WHATSAPP_API_TOKEN) belum diisi pada file .env.');
        }

        $apiUrl = trim((string) config('services.whatsapp.api_url', 'https://api.fonnte.com/send'))
            ?: 'https://api.fonnte.com/send';

        $response = Http::timeout(6)
            ->asForm()
            ->withHeaders([
                'Authorization' => $token,
            ])
            ->post($apiUrl, [
                'target' => $targetPhone,
                'message' => $message,
                'countryCode' => (string) config('services.whatsapp.country_code', '62'),
            ]);

        $data = $response->json();

        if (! $response->successful() || ! is_array($data) || ($data['status'] ?? false) !== true) {
            $reason = is_array($data)
                ? (string) ($data['reason'] ?? $data['detail'] ?? ('HTTP '.$response->status()))
                : ('HTTP '.$response->status());

            throw new RuntimeException("Gagal mengirim WhatsApp via Fonnte: {$reason}");
        }

        $rawId = $data['id'] ?? null;
        $providerId = is_array($rawId)
            ? trim((string) ($rawId[0] ?? ''))
            : trim((string) ($rawId ?? ''));

        $msgId = $providerId !== '' ? 'WA-FONNTE-'.$providerId : ('WA-FONNTE-'.strtoupper(Str::random(10)));

        try {
            Log::channel('invoices')->info('Invoice Bubble Chat sent via Fonnte WhatsApp API', [
                'invoice_number' => $invoice->invoice_number,
                'sender' => config('services.whatsapp.sender', '083128848371'),
                'recipient' => $targetPhone,
                'message_id' => $msgId,
            ]);
        } catch (\Throwable) {
            // Never fail a successfully sent WhatsApp message due to log stream issues
        }

        return $msgId;
    }

    public function normalizePhone(string $rawPhone): string
    {
        $digits = preg_replace('/[^0-9]/', '', trim($rawPhone)) ?? '';

        if (strlen($digits) < 8 || strlen($digits) > 16) {
            throw new RuntimeException('Format nomor WhatsApp penerima tidak valid.');
        }

        $countryCode = preg_replace('/[^0-9]/', '', (string) config('services.whatsapp.country_code', '62')) ?: '62';

        if (str_starts_with($digits, '0')) {
            return $countryCode.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return $countryCode.$digits;
        }

        return $digits;
    }

    public function formatBubbleChatMessage(Invoice $invoice): string
    {
        $invoice->loadMissing([
            'order.items',
            'order.table',
            'order.promotion',
            'order.rewardRedemption.reward',
            'order.paidPayment',
        ]);

        $order = $invoice->order;
        $snapshot = is_array($invoice->snapshot) ? $invoice->snapshot : [];

        $outletName = (string) ($snapshot['outlet_name'] ?? '774 HUB');
        $customerName = (string) ($snapshot['customer_name'] ?? $order?->customer_name ?? 'Pelanggan');
        $invoiceNumber = (string) ($snapshot['invoice_number'] ?? $invoice->invoice_number);
        $orderNumber = (string) ($snapshot['order_number'] ?? $order?->order_number ?? '-');
        $orderCode = (string) ($snapshot['order_code'] ?? $order?->order_code ?? '-');
        $tableLabel = (string) ($snapshot['table_label'] ?? $order?->table?->label ?? 'Takeaway / POS');
        $issuedAt = (string) ($snapshot['issued_at'] ?? ($invoice->issued_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB'));
        $paymentMethod = (string) ($snapshot['payment_method'] ?? $order?->payment_method?->label() ?? 'Tunai');

        $subtotal = (int) ($snapshot['subtotal'] ?? $order?->subtotal ?? 0);
        $discountAmount = (int) ($snapshot['discount_amount'] ?? $order?->discount_amount ?? 0);
        $promoLabel = $snapshot['promotion_name']
            ?? $order?->promotion?->name
            ?? $order?->rewardRedemption?->reward?->name
            ?? null;
        $taxRate = (float) ($snapshot['tax_rate'] ?? $order?->tax_rate ?? 0);
        $taxAmount = (int) ($snapshot['tax_amount'] ?? $order?->tax_amount ?? 0);
        $totalAmount = (int) ($snapshot['total_amount'] ?? $order?->total_amount ?? 0);

        $items = ! empty($snapshot['items']) && is_array($snapshot['items'])
            ? $snapshot['items']
            : ($order?->items?->map(fn ($i) => [
                'product_name' => $i->product_name,
                'quantity' => $i->quantity,
                'line_total' => $i->line_total,
                'note' => $i->note,
            ])->all() ?? []);

        $lines = [
            "*INVOICE DIGITAL — {$outletName}*",
            "Halo *{$customerName}*, pembayaran Anda telah kami terima!",
            '',
            "No. Invoice : {$invoiceNumber}",
            "No. Pesanan : {$orderNumber}",
            "Kode Ambil  : *{$orderCode}* _(Tunjukkan saat ambil pesanan)_",
            "Meja        : {$tableLabel}",
            "Waktu       : {$issuedAt}",
            "Metode      : {$paymentMethod} (Dibayar)",
            '--------------------------------',
        ];

        foreach ($items as $item) {
            $qty = (int) ($item['quantity'] ?? 1);
            $name = (string) ($item['product_name'] ?? 'Menu');
            $lineTotal = $this->formatRupiah((int) ($item['line_total'] ?? 0));
            $lines[] = "• {$qty}x {$name} — {$lineTotal}";

            $note = trim((string) ($item['note'] ?? ''));
            if ($note !== '') {
                $lines[] = "  _Catatan: {$note}_";
            }
        }

        $lines[] = '--------------------------------';
        $lines[] = 'Subtotal    : '.$this->formatRupiah($subtotal);

        if ($discountAmount > 0) {
            $discountLine = 'Diskon      : -'.$this->formatRupiah($discountAmount);
            if (! blank($promoLabel)) {
                $discountLine .= " ({$promoLabel})";
            }
            $lines[] = $discountLine;
        }

        if ($taxAmount > 0) {
            $taxRateText = rtrim(rtrim(number_format($taxRate, 2, '.', ''), '0'), '.');
            $lines[] = "Pajak ({$taxRateText}%) : ".$this->formatRupiah($taxAmount);
        }

        $lines[] = '*TOTAL      : '.$this->formatRupiah($totalAmount).'*';
        $lines[] = '';
        $lines[] = "Pesanan Anda sedang langsung disiapkan oleh Barista/Kitchen kami. Terima kasih telah berkunjung ke *{$outletName}*!";

        if ($order && $this->hasPublicAppUrl()) {
            $pdfUrl = route('order.invoice.pdf', ['public_token' => $order->public_token]);
            $lines[] = '';
            $lines[] = "Unduh PDF: {$pdfUrl}";
        }

        return implode("\n", $lines);
    }

    protected function formatRupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    protected function hasPublicAppUrl(): bool
    {
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return $host !== '' && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }
}
