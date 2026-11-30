@extends('layouts.staff', ['title' => 'Buat Pesanan Manual POS'])

@section('heading', 'Kasir POS — Entri Pesanan Manual (Workstation)')

@section('content')
@php
    $oldItems = collect(old('items', []))->map(function ($row) use ($products) {
        $prod = $products->firstWhere('id', (int) ($row['product_id'] ?? 0));
        if (!$prod) return null;
        return [
            'id' => $prod->id,
            'name' => $prod->name,
            'price' => $prod->price,
            'quantity' => max(1, min(99, (int) ($row['quantity'] ?? 1))),
            'note' => (string) ($row['note'] ?? ''),
        ];
    })->filter()->values();

    $vuePosProps = [
        'categories' => $categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
        'products' => $products->map(fn ($p) => [
            'id' => $p->id,
            'category_id' => $p->category_id,
            'name' => $p->name,
            'price' => (int) $p->price,
            'formatted_price' => $p->formattedPrice(),
            'image_url' => $p->imageUrl(),
            'is_available' => (bool) $p->is_available,
        ])->values()->all(),
        'tables' => $tables->map(fn ($t) => ['id' => $t->id, 'label' => $t->label])->values()->all(),
        'members' => $members->map(fn ($m) => [
            'id' => $m->id,
            'member_code' => $m->member_code,
            'name' => $m->user?->name ?? '',
            'email' => $m->user?->email ?? '',
            'phone' => $m->user?->phone ?? '',
            'points_balance' => (int) $m->points_balance,
        ])->values()->all(),
        'taxRate' => (float) $taxRate,
        'clientRequestId' => (string) old('client_request_id', $clientRequestId),
        'csrfToken' => csrf_token(),
        'storeUrl' => route('pos.orders.store'),
        'initialForm' => [
            'table_id' => old('table_id', ''),
            'member_id' => old('member_id', ''),
            'customer_name' => (string) old('customer_name', ''),
            'customer_email' => (string) old('customer_email', ''),
            'customer_phone' => (string) old('customer_phone', ''),
            'payment_method' => (string) old('payment_method', 'tunai'),
            'confirm_cash_now' => (bool) old('confirm_cash_now', true),
            'cash_received' => old('cash_received', ''),
        ],
        'initialItems' => $oldItems->all(),
    ];
@endphp

<script id="pos-manual-order-props" type="application/json">@json($vuePosProps)</script>
<div data-vue-component="PosManualOrder" data-vue-props-id="pos-manual-order-props">
    <div class="p-8 text-center text-xs text-[#6F6259]">Memuat workstation POS...</div>
</div>
@endsection
