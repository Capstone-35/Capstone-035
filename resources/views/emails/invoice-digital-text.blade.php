Invoice Digital {{ $invoice->invoice_number }} — {{ $snapshot['outlet_name'] ?? '774 HUB' }}

Halo {{ $order?->customer_name ?? ($snapshot['customer_name'] ?? 'Pelanggan') }},

Terima kasih telah memesan di {{ $snapshot['outlet_name'] ?? '774 HUB' }}. Pembayaran Anda telah dikonfirmasi LUNAS. Salinan PDF invoice juga terlampir pada email ini.

Detail Transaksi:
- No. Invoice : {{ $invoice->invoice_number }}
- No. Pesanan : {{ $order?->order_number ?? ($snapshot['order_number'] ?? '-') }}
- Tanggal     : {{ $snapshot['issued_at'] ?? ($invoice->issued_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB') }}
- Meja        : {{ $order?->table?->label ?? ($snapshot['table_label'] ?? 'Takeaway / POS') }}
- Metode Bayar: {{ strtoupper($snapshot['payment_method'] ?? ($order?->payment_method?->value ?? 'Tunai')) }} (LUNAS)
@if($order?->order_code)
- Kode Ambil  : {{ $order->order_code }}
@endif

Rincian Menu:
@foreach($order?->items ?? [] as $item)
- {{ $item->quantity }}x {{ $item->product_name }} — Rp{{ number_format($item->line_total, 0, ',', '.') }}@if($item->note) (Catatan: {{ $item->note }})@endif

@endforeach
@if($order)
Ringkasan Pembayaran:
- Subtotal     : Rp{{ number_format($order->subtotal, 0, ',', '.') }}
@if($order->discount_amount > 0)
- Diskon       : -Rp{{ number_format($order->discount_amount, 0, ',', '.') }}
@endif
@if($order->tax_rate > 0)
- Pajak ({{ rtrim(rtrim(number_format((float) $order->tax_rate, 2, '.', ''), '0'), '.') }}%): Rp{{ number_format($order->tax_amount, 0, ',', '.') }}
@endif
- TOTAL DIBAYAR: Rp{{ number_format($order->total_amount, 0, ',', '.') }}
@endif
@if($invoiceUrl)

Lihat Invoice Online: {{ $invoiceUrl }}
@endif

Terima kasih telah berkunjung ke {{ $snapshot['outlet_name'] ?? '774 HUB' }}.
{{ $snapshot['outlet_address'] ?? 'Jl. Bung Tarjo No. 12, Yogyakarta' }} | Telp: {{ $snapshot['outlet_phone'] ?? '0274-555774' }}
