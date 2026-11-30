<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice Digital {{ $invoice->invoice_number }} — 774 HUB</title>
</head>
<body style="margin:0; padding:24px 12px; background-color:#FAF6EF; font-family:Arial, Helvetica, sans-serif; color:#1F1A17;">
    @php
        $outletName = $snapshot['outlet_name'] ?? '774 HUB — Coffee & Roastery';
        $outletAddress = $snapshot['outlet_address'] ?? 'Jl. Bung Tarjo No. 12, Yogyakarta';
        $outletPhone = $snapshot['outlet_phone'] ?? '0274-555774';
        $issuedAt = $snapshot['issued_at'] ?? ($invoice->issued_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB');
        $paymentMethod = $snapshot['payment_method'] ?? strtoupper($order?->payment_method?->value ?? 'Tunai');
    @endphp

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px; margin:0 auto; background-color:#FFFFFF; border:1px solid #E6DED2; border-radius:16px; overflow:hidden;">
        <!-- Header -->
        <tr>
            <td style="background-color:#3B2A20; padding:24px; color:#FAF6EF;">
                <div style="font-size:11px; letter-spacing:1.5px; text-transform:uppercase; color:#D6CBBC; font-weight:bold;">
                    Invoice Digital Resmi
                </div>
                <div style="font-size:22px; font-weight:bold; margin-top:4px;">
                    {{ $outletName }}
                </div>
                <div style="font-size:12px; color:#E6DED2; margin-top:4px;">
                    {{ $outletAddress }} • Telp: {{ $outletPhone }}
                </div>
            </td>
        </tr>

        <!-- Body -->
        <tr>
            <td style="padding:24px;">
                <p style="margin:0 0 12px; font-size:14px; line-height:1.5;">
                    Halo <strong>{{ $order?->customer_name ?? ($snapshot['customer_name'] ?? 'Pelanggan') }}</strong>,
                </p>
                <p style="margin:0 0 20px; font-size:13px; color:#6F6259; line-height:1.6;">
                    Terima kasih telah memesan di <strong>{{ $outletName }}</strong>. Pembayaran Anda telah dikonfirmasi <strong>LUNAS</strong>. Berikut ringkasan transaksi Anda (salinan PDF juga terlampir pada email ini):
                </p>

                <!-- Meta Box -->
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#FAF6EF; border:1px solid #E6DED2; border-radius:12px; margin-bottom:20px;">
                    <tr>
                        <td style="padding:14px 16px; font-size:12px; line-height:1.7;">
                            <div><span style="color:#6F6259;">No. Invoice:</span> <strong>{{ $invoice->invoice_number }}</strong></div>
                            <div><span style="color:#6F6259;">No. Pesanan:</span> <strong>{{ $order?->order_number ?? ($snapshot['order_number'] ?? '-') }}</strong></div>
                            <div><span style="color:#6F6259;">Tanggal:</span> {{ $issuedAt }}</div>
                            <div><span style="color:#6F6259;">Meja:</span> {{ $order?->table?->label ?? ($snapshot['table_label'] ?? 'Takeaway / POS') }}</div>
                            <div><span style="color:#6F6259;">Metode Bayar:</span> <strong>{{ strtoupper($paymentMethod) }}</strong> (LUNAS)</div>
                        </td>
                        @if($order?->order_code)
                            <td style="padding:14px 16px; text-align:right; vertical-align:middle; width:140px;">
                                <div style="display:inline-block; background-color:#3B2A20; color:#FAF6EF; border-radius:10px; padding:10px 14px; text-align:center;">
                                    <div style="font-size:10px; letter-spacing:1px; color:#D6CBBC;">KODE AMBIL</div>
                                    <div style="font-size:20px; font-weight:bold; letter-spacing:3px; margin-top:2px;">{{ $order->order_code }}</div>
                                </div>
                            </td>
                        @endif
                    </tr>
                </table>

                <!-- Items Table -->
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="border-bottom:2px solid #3B2A20; text-align:left; color:#3B2A20;">
                            <th style="padding:8px 0;">Menu</th>
                            <th style="padding:8px 6px; text-align:center;">Qty</th>
                            <th style="padding:8px 0; text-align:right;">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order?->items ?? [] as $item)
                            <tr style="border-bottom:1px solid #F2ECE1;">
                                <td style="padding:10px 0;">
                                    <strong>{{ $item->product_name }}</strong>
                                    <div style="font-size:11px; color:#6F6259;">Rp{{ number_format($item->unit_price, 0, ',', '.') }} / porsi</div>
                                    @if($item->note)
                                        <div style="font-size:11px; color:#A9552F;">Catatan: {{ $item->note }}</div>
                                    @endif
                                </td>
                                <td style="padding:10px 6px; text-align:center;">{{ $item->quantity }}x</td>
                                <td style="padding:10px 0; text-align:right; font-weight:bold;">Rp{{ number_format($item->line_total, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <!-- Totals -->
                @if($order)
                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:14px; font-size:13px;">
                        <tr>
                            <td style="padding:4px 0; color:#6F6259;">Subtotal</td>
                            <td style="padding:4px 0; text-align:right;">Rp{{ number_format($order->subtotal, 0, ',', '.') }}</td>
                        </tr>
                        @if($order->discount_amount > 0)
                            <tr>
                                <td style="padding:4px 0; color:#1F7A4C;">
                                    Diskon ({{ $order->promotion?->name ?? $order->rewardRedemption?->reward?->name ?? 'Promo' }})
                                </td>
                                <td style="padding:4px 0; text-align:right; color:#1F7A4C; font-weight:bold;">
                                    -Rp{{ number_format($order->discount_amount, 0, ',', '.') }}
                                </td>
                            </tr>
                        @endif
                        @if($order->tax_rate > 0)
                            <tr>
                                <td style="padding:4px 0; color:#6F6259;">
                                    Pajak ({{ rtrim(rtrim(number_format((float) $order->tax_rate, 2, '.', ''), '0'), '.') }}%)
                                </td>
                                <td style="padding:4px 0; text-align:right;">Rp{{ number_format($order->tax_amount, 0, ',', '.') }}</td>
                            </tr>
                        @endif
                        <tr>
                            <td style="padding:10px 0 0; border-top:2px solid #3B2A20; font-size:15px; font-weight:bold; color:#3B2A20;">
                                TOTAL DIBAYAR
                            </td>
                            <td style="padding:10px 0 0; border-top:2px solid #3B2A20; text-align:right; font-size:15px; font-weight:bold; color:#3B2A20;">
                                Rp{{ number_format($order->total_amount, 0, ',', '.') }}
                            </td>
                        </tr>
                    </table>
                @endif

                @if($invoiceUrl)
                    <div style="text-align:center; margin-top:24px;">
                        <a href="{{ $invoiceUrl }}"
                           style="display:inline-block; background-color:#A9552F; color:#FFFFFF; text-decoration:none; font-size:13px; font-weight:bold; padding:12px 22px; border-radius:10px;">
                            Lihat Invoice Online
                        </a>
                    </div>
                @endif
            </td>
        </tr>

        <!-- Footer -->
        <tr>
            <td style="background-color:#F2ECE1; padding:16px 24px; text-align:center; font-size:11px; color:#6F6259;">
                Email ini dikirim secara otomatis oleh sistem <strong>{{ $outletName }}</strong>.<br>
                Simpan email atau lampiran PDF ini sebagai bukti pembayaran resmi Anda.
            </td>
        </tr>
    </table>
</body>
</html>
