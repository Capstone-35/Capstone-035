<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Struk {{ $order->order_number }} — 774 HUB</title>
    <style>
        @page {
            size: {{ $paperWidth }}mm auto;
            margin: 0;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 20px 12px 32px;
            background: #f2ece1;
            color: #111111;
            font-family: 'Courier New', Courier, monospace;
            font-size: {{ $paperWidth === 58 ? '11px' : '12px' }};
            line-height: 1.4;
        }

        .toolbar {
            max-width: 420px;
            margin: 0 auto 16px;
            padding: 12px 14px;
            background: #ffffff;
            border: 1px solid #d6cbbc;
            border-radius: 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-family: system-ui, -apple-system, sans-serif;
            box-shadow: 0 2px 8px rgba(31, 26, 23, 0.06);
        }

        .toolbar-group {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 8px 12px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #d6cbbc;
            background: #ffffff;
            color: #3b2a20;
        }

        .btn:hover {
            background: #faf6ef;
        }

        .btn-primary {
            background: #3b2a20;
            border-color: #3b2a20;
            color: #faf6ef;
        }

        .btn-primary:hover {
            background: #2a1e17;
        }

        .btn-active {
            background: #a9552f;
            border-color: #a9552f;
            color: #ffffff;
        }

        .receipt-sheet {
            width: {{ $paperWidth }}mm;
            max-width: 100%;
            margin: 0 auto;
            padding: {{ $paperWidth === 58 ? '10px 8px' : '14px 12px' }};
            background: #ffffff;
            border: 1px solid #e6ded2;
            box-shadow: 0 4px 16px rgba(31, 26, 23, 0.08);
        }

        .center {
            text-align: center;
        }

        .right {
            text-align: right;
        }

        .bold {
            font-weight: 700;
        }

        .store-name {
            font-size: {{ $paperWidth === 58 ? '14px' : '16px' }};
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .muted {
            color: #444444;
            font-size: {{ $paperWidth === 58 ? '10px' : '11px' }};
        }

        .divider {
            border: 0;
            border-top: 1px dashed #222222;
            margin: 8px 0;
        }

        .divider-solid {
            border: 0;
            border-top: 1px solid #222222;
            margin: 8px 0;
        }

        .row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 8px;
        }

        .row-label {
            flex-shrink: 0;
        }

        .row-value {
            text-align: right;
            word-break: break-word;
        }

        .code-box {
            margin: 8px 0;
            padding: 6px 8px;
            border: 1px dashed #111111;
            text-align: center;
        }

        .code-value {
            font-size: {{ $paperWidth === 58 ? '16px' : '18px' }};
            font-weight: 700;
            letter-spacing: 3px;
        }

        .item-block {
            margin-bottom: 6px;
        }

        .item-name {
            font-weight: 700;
            word-break: break-word;
        }

        .item-note {
            font-size: {{ $paperWidth === 58 ? '10px' : '11px' }};
            font-style: italic;
            padding-left: 8px;
        }

        .total-row {
            font-size: {{ $paperWidth === 58 ? '13px' : '14px' }};
            font-weight: 700;
        }

        .status-tag {
            display: inline-block;
            margin-top: 4px;
            padding: 2px 6px;
            border: 1px solid #111111;
            font-weight: 700;
            font-size: 11px;
            letter-spacing: 0.5px;
        }

        @media print {
            body {
                margin: 0;
                padding: 0;
                background: #ffffff;
            }

            .no-print {
                display: none !important;
            }

            .receipt-sheet {
                width: {{ $paperWidth }}mm;
                margin: 0;
                padding: 3mm 2.5mm;
                border: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    @php
        $isPaid = in_array($order->status->value, ['Dibayar', 'Diproses', 'Siap', 'Selesai'], true);
        $printedAt = now()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s');
        $createdAt = $order->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i');
        $cashReceived = $latestPayment?->cash_received;
        $changeAmount = $cashReceived !== null ? max(0, (int) $cashReceived - (int) $order->total_amount) : null;
    @endphp

    <!-- On-screen print toolbar (hidden when printing) -->
    <div class="toolbar no-print">
        <div class="toolbar-group">
            <button type="button" class="btn btn-primary" onclick="window.print()">
                Cetak Struk
            </button>
            <a href="{{ route('pos.orders.receipt', ['order' => $order->order_number, 'paper' => 58]) }}"
               class="btn {{ $paperWidth === 58 ? 'btn-active' : '' }}">
                58mm
            </a>
            <a href="{{ route('pos.orders.receipt', ['order' => $order->order_number, 'paper' => 80]) }}"
               class="btn {{ $paperWidth === 80 ? 'btn-active' : '' }}">
                80mm
            </a>
        </div>
        <div class="toolbar-group">
            <a href="{{ route('pos.orders.show', ['order' => $order->order_number]) }}" class="btn">
                Kembali
            </a>
        </div>
    </div>

    <!-- Thermal Receipt Content -->
    <main class="receipt-sheet">
        <div class="center">
            <div class="store-name">{{ $outletName }}</div>
            <div class="muted">{{ $outletAddress }}</div>
            <div class="muted">Telp: {{ $outletPhone }}</div>
            <div class="status-tag">
                {{ $isPaid ? 'STRUK PEMBAYARAN • LUNAS' : 'TAGIHAN SEMENTARA (BELUM LUNAS)' }}
            </div>
        </div>

        <hr class="divider">

        <div class="row">
            <span class="row-label">No. Order</span>
            <span class="row-value bold">{{ $order->order_number }}</span>
        </div>
        @if($order->invoice)
            <div class="row">
                <span class="row-label">Invoice</span>
                <span class="row-value">{{ $order->invoice->invoice_number }}</span>
            </div>
        @endif
        <div class="row">
            <span class="row-label">Tanggal</span>
            <span class="row-value">{{ $createdAt }} WIB</span>
        </div>
        <div class="row">
            <span class="row-label">Kasir</span>
            <span class="row-value">{{ $cashierName }}</span>
        </div>
        <div class="row">
            <span class="row-label">Meja</span>
            <span class="row-value">{{ $order->table?->label ?? 'Takeaway / POS' }}</span>
        </div>
        <div class="row">
            <span class="row-label">Pelanggan</span>
            <span class="row-value">{{ $order->customer_name }}</span>
        </div>
        @if($order->member)
            <div class="row">
                <span class="row-label">Member</span>
                <span class="row-value">{{ $order->member->member_code }}</span>
            </div>
        @endif

        <div class="code-box">
            <div class="muted">KODE PENGAMBILAN</div>
            <div class="code-value">{{ $order->order_code }}</div>
        </div>

        <hr class="divider">

        @foreach($order->items as $item)
            <div class="item-block">
                <div class="item-name">{{ $item->product_name }}</div>
                <div class="row">
                    <span>{{ $item->quantity }} x Rp{{ number_format($item->unit_price, 0, ',', '.') }}</span>
                    <span class="bold">Rp{{ number_format($item->line_total, 0, ',', '.') }}</span>
                </div>
                @if($item->note)
                    <div class="item-note">* {{ $item->note }}</div>
                @endif
            </div>
        @endforeach

        <hr class="divider">

        <div class="row">
            <span>Subtotal</span>
            <span>Rp{{ number_format($order->subtotal, 0, ',', '.') }}</span>
        </div>

        @if($order->discount_amount > 0)
            <div class="row">
                <span>Diskon ({{ $order->promotion?->name ?? $order->rewardRedemption?->reward?->name ?? 'Promo' }})</span>
                <span>-Rp{{ number_format($order->discount_amount, 0, ',', '.') }}</span>
            </div>
        @endif

        @if($order->tax_rate > 0)
            <div class="row">
                <span>Pajak ({{ rtrim(rtrim(number_format((float) $order->tax_rate, 2, '.', ''), '0'), '.') }}%)</span>
                <span>Rp{{ number_format($order->tax_amount, 0, ',', '.') }}</span>
            </div>
        @endif

        <hr class="divider-solid">

        <div class="row total-row">
            <span>TOTAL</span>
            <span>Rp{{ number_format($order->total_amount, 0, ',', '.') }}</span>
        </div>

        <hr class="divider">

        <div class="row">
            <span>Metode Bayar</span>
            <span class="bold">{{ strtoupper($order->payment_method?->value ?? '-') }}</span>
        </div>
        <div class="row">
            <span>Status</span>
            <span class="bold">{{ $order->status->value }}</span>
        </div>
        @if($cashReceived !== null)
            <div class="row">
                <span>Tunai Diterima</span>
                <span>Rp{{ number_format($cashReceived, 0, ',', '.') }}</span>
            </div>
            <div class="row">
                <span>Kembalian</span>
                <span class="bold">Rp{{ number_format($changeAmount, 0, ',', '.') }}</span>
            </div>
        @endif

        <hr class="divider">

        <div class="center muted">
            <div class="bold" style="color: #111111;">Terima kasih atas kunjungan Anda!</div>
            <div>Simpan struk ini sebagai bukti transaksi.</div>
            <div style="margin-top: 4px;">Dicetak: {{ $printedAt }} WIB</div>
        </div>
    </main>

    @if($autoPrint)
        <script>
            window.addEventListener('load', function () {
                setTimeout(function () {
                    window.print();
                }, 250);
            });
        </script>
    @endif
</body>
</html>
