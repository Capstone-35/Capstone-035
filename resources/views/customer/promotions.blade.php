@extends('layouts.customer', ['title' => 'Promosi Behavioral Member'])

@section('content')
<div class="space-y-4">
    <div class="bg-[#3B2A20] text-[#FAF6EF] rounded-2xl p-5 shadow-sm">
        <span class="inline-block px-2.5 py-0.5 rounded-full bg-[#A9552F] text-white text-xs font-extrabold uppercase">
            Behavioral Promotion Engine (RFM)
        </span>
        <h1 class="mt-2 text-xl font-extrabold">Promosi Khusus Member 774 HUB</h1>
        <p class="mt-1 text-xs text-[#FAF6EF]/80">
            Sistem promosi 774 HUB memberikan penawaran otomatis berdasarkan kebiasaan kunjungan, frekuensi repeat order, dan jam sepi (Slow Hour).
        </p>

        @if(!$member)
            <!-- D13: Guest sees promos as information with CTA "Daftar untuk memakai promo" -->
            <div class="mt-4 pt-3 border-t border-white/15 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                <span class="text-xs font-semibold">Seluruh promosi dan voucher reward berlaku khusus untuk Member.</span>
                <a href="{{ route('register') }}" class="min-h-[42px] inline-flex items-center justify-center px-4 py-2 rounded-xl bg-[#A9552F] text-white text-xs font-extrabold hover:bg-[#8E4423] transition shrink-0">
                    Daftar untuk memakai promo →
                </a>
            </div>
        @else
            <div class="mt-3 pt-3 border-t border-white/15 flex flex-wrap items-center justify-between gap-2 text-xs">
                <span class="text-[#FAF6EF]/85">Diurutkan otomatis berdasarkan ketersediaan voucher untuk akun Anda.</span>
                <span class="px-2.5 py-1 rounded-full bg-[#1F7A4C] text-white font-extrabold shrink-0">
                    {{ count($eligibleIds) }} / {{ $promotions->count() }} Voucher Tersedia
                </span>
            </div>
        @endif
    </div>

    @if($promotions->isEmpty())
        <x-empty-state
            title="Belum Ada Promosi Aktif Saat Ini"
            description="Pantau terus halaman ini untuk penawaran spesial Member berikutnya."
            :action-url="route('menu.index')"
            action-label="Lihat Menu"
        />
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($promotions as $promo)
                @php
                    $isEligible = in_array($promo->id, $eligibleIds, true);
                    $meta = $promoMeta[$promo->id] ?? [
                        'state' => $isEligible ? 'eligible_pick_menu' : 'ineligible',
                        'shortfall' => 0,
                        'remaining_member_quota' => null,
                        'ineligible_reason' => 'Belum Memenuhi Kriteria',
                    ];
                    $cardClass = !$member
                        ? 'bg-white border-[#E6DED2]'
                        : ($isEligible ? 'bg-white border-[#86EFAC] ring-1 ring-[#86EFAC]/40' : 'bg-[#FAF6EF]/75 border-[#E6DED2] opacity-80');
                @endphp
                <div class="{{ $cardClass }} rounded-2xl border p-4 sm:p-5 shadow-sm flex flex-col justify-between transition">
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="px-2.5 py-0.5 rounded-full bg-[#F2ECE1] text-[#3B2A20] text-[11px] font-bold">
                                {{ $promo->rule_type->label() }}
                            </span>
                            @if($member)
                                @if($meta['state'] === 'ready_checkout')
                                    <span class="px-2.5 py-0.5 rounded-full bg-[#DCFCE7] text-[#166534] text-[11px] font-extrabold">
                                        Siap Dipakai
                                    </span>
                                @elseif($meta['state'] === 'eligible_need_more')
                                    <span class="px-2.5 py-0.5 rounded-full bg-[#FEF3C7] text-[#92400E] text-[11px] font-extrabold">
                                        Kurang Rp{{ number_format($meta['shortfall'], 0, ',', '.') }}
                                    </span>
                                @elseif($isEligible)
                                    <span class="px-2.5 py-0.5 rounded-full bg-[#DCFCE7] text-[#166534] text-[11px] font-extrabold">
                                        Dapat Digunakan
                                    </span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full bg-[#E6DED2]/70 text-[#6F6259] text-[11px] font-bold">
                                        Belum Tersedia
                                    </span>
                                @endif
                            @endif
                        </div>

                        <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                            <span class="inline-block px-2.5 py-0.5 rounded-lg bg-[#FEF3C7] text-[#92400E] text-xs font-extrabold">
                                {{ $promo->benefitLabel() }}
                            </span>
                            <span class="font-mono text-xs font-extrabold text-[#A9552F] break-all">
                                Kode: {{ $promo->code }}
                            </span>
                        </div>

                        <h2 class="mt-2 text-base font-extrabold text-[#1F1A17]">{{ $promo->name }}</h2>
                        <p class="mt-1 text-xs text-[#6F6259]">{{ $promo->description }}</p>
                    </div>

                    <div class="mt-4 pt-3 border-t border-[#F2ECE1] flex flex-wrap items-center justify-between gap-2.5 text-xs">
                        <div class="text-[#6F6259]">
                            <div>Min. Transaksi: <strong class="text-[#1F1A17]">Rp{{ number_format($promo->min_transaction, 0, ',', '.') }}</strong></div>
                            @if($member && $isEligible && $meta['remaining_member_quota'] !== null)
                                <div class="text-[11px] text-[#166534] font-semibold mt-0.5">Sisa kuota Anda: {{ $meta['remaining_member_quota'] }}x pakai</div>
                            @endif
                            @if($promo->starts_at && $promo->ends_at)
                                <div class="text-[11px] mt-0.5">Berlaku: {{ $promo->starts_at->format('d M Y') }} – {{ $promo->ends_at->format('d M Y') }}</div>
                            @endif
                        </div>

                        @if($member)
                            @if($meta['state'] === 'ready_checkout')
                                <a href="{{ route('checkout.index', ['promotion_id' => $promo->id]) }}"
                                   class="min-h-[42px] inline-flex items-center justify-center px-3.5 py-2 rounded-xl bg-[#1F7A4C] text-white font-bold hover:bg-emerald-800 transition">
                                    Pakai di Checkout
                                </a>
                            @elseif($meta['state'] === 'eligible_need_more')
                                <a href="{{ route('menu.index') }}"
                                   class="min-h-[42px] inline-flex items-center justify-center px-3.5 py-2 rounded-xl bg-[#A9552F] text-white font-bold hover:bg-[#8E4423] transition">
                                    Tambah Menu (+Rp{{ number_format($meta['shortfall'], 0, ',', '.') }})
                                </a>
                            @elseif($isEligible)
                                <a href="{{ route('menu.index') }}"
                                   class="min-h-[42px] inline-flex items-center justify-center px-3.5 py-2 rounded-xl bg-[#1F7A4C] text-white font-bold hover:bg-emerald-800 transition">
                                    Pilih Menu & Pakai
                                </a>
                            @else
                                <span class="px-3 py-1.5 rounded-xl bg-[#FAF6EF] border border-[#E6DED2] text-[#6F6259] font-semibold">
                                    {{ $meta['ineligible_reason'] ?? 'Belum Memenuhi Kriteria' }}
                                </span>
                            @endif
                        @else
                            <a href="{{ route('register') }}" class="min-h-[42px] inline-flex items-center justify-center px-3.5 py-2 rounded-xl bg-[#3B2A20] text-[#FAF6EF] font-bold hover:bg-[#2A1E17] transition">
                                Daftar untuk memakai promo
                            </a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
