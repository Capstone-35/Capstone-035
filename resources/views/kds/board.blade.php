@extends('layouts.kds')

@section('content')
@php
    $serializeKdsOrder = fn ($o) => [
        'order_number' => $o->order_number,
        'short_number' => $o->shortNumber(),
        'order_code' => $o->order_code,
        'source' => strtoupper((string) $o->source),
        'table_label' => $o->table?->label ?? 'Takeaway/POS',
        'customer_name' => $o->customer_name,
        'status' => $o->status->value,
        'paid_at' => $o->paid_at?->timezone('Asia/Jakarta')->format('H:i:s'),
        'processing_at' => $o->processing_at?->timezone('Asia/Jakarta')->format('H:i:s'),
        'ready_at' => $o->ready_at?->timezone('Asia/Jakarta')->format('H:i:s'),
        'items' => $o->items->map(fn ($it) => [
            'product_name' => $it->product_name,
            'quantity' => (int) $it->quantity,
            'note' => $it->note,
        ])->values()->all(),
    ];

    $vueKdsProps = [
        'initialOrders' => collect()
            ->merge($paidOrders->map($serializeKdsOrder))
            ->merge($processingOrders->map($serializeKdsOrder))
            ->merge($readyOrders->map($serializeKdsOrder))
            ->values()
            ->all(),
        'feedUrl' => route('kds.feed'),
        'actionBaseUrl' => url('/kds/orders'),
    ];
@endphp

<script id="kds-board-props" type="application/json">@json($vueKdsProps)</script>
<div data-vue-component="KdsBoard" data-vue-props-id="kds-board-props">
    <!-- Server-rendered fallback (progressively replaced by Vue 3 KdsBoard) -->
    <div class="mb-4 grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
        <div class="p-3.5 rounded-2xl bg-blue-950/80 border border-blue-500/50 flex items-center justify-between gap-2 min-w-0">
            <div class="min-w-0">
                <div class="text-xs uppercase font-extrabold text-blue-300 truncate">1. Pesanan Baru (Dibayar)</div>
                <div class="text-2xl font-black text-white tabular-nums mt-0.5">{{ $paidOrders->count() }}</div>
            </div>
            <span class="w-3 h-3 rounded-full bg-blue-400 shrink-0"></span>
        </div>
        <div class="p-3.5 rounded-2xl bg-indigo-950/80 border border-indigo-500/50 flex items-center justify-between gap-2 min-w-0">
            <div class="min-w-0">
                <div class="text-xs uppercase font-extrabold text-indigo-300 truncate">2. Sedang Diproses</div>
                <div class="text-2xl font-black text-white tabular-nums mt-0.5">{{ $processingOrders->count() }}</div>
            </div>
            <span class="w-3 h-3 rounded-full bg-indigo-400 animate-ping shrink-0"></span>
        </div>
        <div class="p-3.5 rounded-2xl bg-teal-950/80 border border-teal-500/50 flex items-center justify-between gap-2 min-w-0">
            <div class="min-w-0">
                <div class="text-xs uppercase font-extrabold text-teal-300 truncate">3. Siap Diserahkan</div>
                <div class="text-2xl font-black text-white tabular-nums mt-0.5">{{ $readyOrders->count() }}</div>
            </div>
            <span class="w-3 h-3 rounded-full bg-teal-400 shrink-0"></span>
        </div>
    </div>
    @foreach($paidOrders as $o)<span class="sr-only">{{ $o->order_number }} {{ $o->customer_name }}</span>@endforeach
    @foreach($processingOrders as $o)<span class="sr-only">{{ $o->order_number }} {{ $o->customer_name }}</span>@endforeach
    @foreach($readyOrders as $o)<span class="sr-only">{{ $o->order_number }} {{ $o->customer_name }}</span>@endforeach
</div>
@endsection
