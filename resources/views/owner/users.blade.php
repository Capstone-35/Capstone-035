@extends('layouts.staff', ['title' => 'Daftar Pengguna Owner'])

@section('heading', 'Owner — Daftar Pengguna & Hak Akses')

@section('content')
<div class="space-y-4">
    <div class="bg-white rounded-2xl border border-[#E6DED2] shadow-sm overflow-hidden">
        <div class="p-4 border-b border-[#E6DED2] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-extrabold text-[#1F1A17]">Daftar Akun Pengguna Staf & Owner</h3>
                <p class="text-xs text-[#6F6259] mt-0.5">Pengelolaan akun dan perubahan hak akses staf hanya dapat dilakukan oleh Manager.</p>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-[#F2ECE1] text-[#3B2A20] text-[11px] font-bold uppercase tracking-wider whitespace-nowrap shrink-0">
                Read-Only
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[540px] text-left text-xs">
                <thead class="bg-[#F2ECE1] border-b border-[#E6DED2] text-[#3B2A20] font-extrabold uppercase">
                    <tr>
                        <th class="px-4 py-3 whitespace-nowrap">Nama</th>
                        <th class="px-4 py-3">Email & Kontak</th>
                        <th class="px-4 py-3 whitespace-nowrap">Peran (Role)</th>
                        <th class="px-4 py-3 text-center whitespace-nowrap">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#F2ECE1]">
                    @forelse($staffUsers as $usr)
                        @php
                            $staffRole = $usr->getRoleNames()->first(fn ($r) => in_array($r, ['kasir', 'kitchen', 'manager', 'owner'], true)) ?? 'kasir';
                        @endphp
                        <tr class="hover:bg-[#FAF6EF]/60">
                            <td class="px-4 py-3.5 font-bold text-[#1F1A17] whitespace-nowrap">
                                {{ $usr->name }}
                                @if(auth()->id() === $usr->id)
                                    <span class="ml-1.5 px-2 py-0.5 rounded-full bg-[#FAF6EF] border border-[#E6DED2] text-[10px] font-semibold text-[#6F6259]">Sesi Anda</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-[#6F6259]">
                                <div class="break-all">{{ $usr->email }}</div>
                                <div class="text-[11px]">{{ $usr->phone ?: '—' }}</div>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="px-2.5 py-0.5 rounded-full bg-[#3B2A20] text-white font-bold uppercase text-[10px]">
                                    {{ $staffRole }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $usr->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">
                                    {{ $usr->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-8 text-center text-[#6F6259]">Belum ada akun staf terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
