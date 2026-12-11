<script setup>
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    table: { type: Object, required: true },
    member: { type: Object, default: null },
    eligiblePromos: { type: Array, default: () => [] },
    activeVouchers: { type: Array, default: () => [] },
    initialPromoId: { type: Number, default: null },
    initialVoucherId: { type: Number, default: null },
    initialPricing: { type: Object, required: true },
    initialForm: { type: Object, required: true },
    clientRequestId: { type: String, required: true },
    csrfToken: { type: String, required: true },
    routes: { type: Object, required: true },
});

const selectedPromoId = ref(props.initialPromoId);
const selectedVoucherId = ref(props.initialVoucherId);
const pricing = ref({ ...props.initialPricing });
const loadingPreview = ref(false);
const submitting = ref(false);

const form = reactive({
    customer_name: props.initialForm.customer_name || '',
    customer_email: props.initialForm.customer_email || '',
    customer_phone: props.initialForm.customer_phone || '',
    payment_method: props.initialForm.payment_method || 'qris',
});

const taxRateFormatted = computed(() => {
    const num = Number(pricing.value.tax_rate || 0);
    return Number.isInteger(num) ? String(num) : num.toFixed(2).replace(/\.?0+$/, '');
});

function formatRupiah(amount) {
    return 'Rp' + Number(amount || 0).toLocaleString('id-ID');
}

async function selectBenefit(promoId = null, voucherId = null) {
    if (loadingPreview.value) return;
    loadingPreview.value = true;
    try {
        const params = {};
        if (promoId) params.promotion_id = promoId;
        if (voucherId) params.reward_redemption_id = voucherId;
        const { data } = await window.axios.get(props.routes.checkoutPreview, { params });
        if (data?.ok && data?.pricing) {
            selectedPromoId.value = data.selected_promo_id ?? null;
            selectedVoucherId.value = data.selected_voucher_id ?? null;
            pricing.value = data.pricing;
        }
    } catch (e) {
        console.error('Failed to preview promo/voucher pricing', e);
    } finally {
        loadingPreview.value = false;
    }
}

function handleSubmit(e) {
    if (submitting.value) {
        e.preventDefault();
        return;
    }
    submitting.value = true;
}
</script>

<template>
    <div class="max-w-5xl mx-auto space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg sm:text-xl font-extrabold text-[#1F1A17]">Checkout Pesanan</h1>
            <a
                :href="routes.cart"
                class="min-h-[40px] inline-flex items-center px-3 rounded-xl bg-[#F2ECE1] text-xs font-bold text-[#3B2A20] hover:bg-[#E6DED2] transition"
            >
                ← Ubah Keranjang
            </a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <div class="lg:col-span-7 space-y-4">
                <!-- Member Promo & Voucher Selector (Live Server Pricing without Page Reload) -->
                <div v-if="member" class="bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div class="min-w-0">
                            <h2 class="text-sm font-extrabold text-[#1F1A17]">Promo Behavioral & Voucher Reward Member</h2>
                            <p class="text-xs text-[#6F6259]">Maksimal 1 promo atau 1 voucher reward dapat dipilih per transaksi.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <span class="px-2.5 py-1 rounded-full bg-[#F2ECE1] text-[#3B2A20] text-xs font-bold whitespace-nowrap">
                                {{ Number(member.points_balance).toLocaleString('id-ID') }} Poin
                            </span>
                            <a
                                v-if="routes.loyalty"
                                :href="routes.loyalty"
                                class="min-h-[32px] inline-flex items-center px-3 py-1 rounded-full bg-[#A9552F] text-white text-xs font-bold hover:bg-[#8E4423] transition whitespace-nowrap"
                            >
                                Tukar Poin jadi Voucher →
                            </a>
                        </div>
                    </div>

                    <div
                        v-if="activeVouchers.length === 0 && member.redeemable_rewards_count > 0 && routes.loyalty"
                        class="mb-3 p-3 rounded-xl bg-[#FAF6EF] border border-[#E6DED2] flex flex-wrap items-center justify-between gap-2 text-xs text-[#3B2A20]"
                    >
                        <span>
                            Anda punya <strong>{{ Number(member.points_balance).toLocaleString('id-ID') }} Poin</strong>
                            (cukup untuk {{ member.redeemable_rewards_count }} pilihan voucher reward).
                        </span>
                        <a :href="routes.loyalty" class="font-extrabold text-[#A9552F] hover:underline whitespace-nowrap">
                            Tukar sekarang →
                        </a>
                    </div>

                    <div class="space-y-2 text-xs" :class="{ 'opacity-60 pointer-events-none': loadingPreview }">
                        <button
                            type="button"
                            @click="selectBenefit(null, null)"
                            class="w-full text-left p-3 rounded-xl border transition cursor-pointer"
                            :class="
                                !selectedPromoId && !selectedVoucherId
                                    ? 'border-[#3B2A20] bg-[#FAF6EF] font-bold'
                                    : 'border-[#E6DED2] hover:bg-[#FAF6EF]'
                            "
                        >
                            Tanpa Promo / Voucher
                        </button>

                        <button
                            v-for="promo in eligiblePromos"
                            :key="'promo-' + promo.id"
                            type="button"
                            @click="selectBenefit(promo.id, null)"
                            class="w-full text-left p-3 rounded-xl border transition cursor-pointer"
                            :class="
                                selectedPromoId === promo.id
                                    ? 'border-[#A9552F] bg-[#A9552F]/10 font-bold'
                                    : 'border-[#E6DED2] hover:bg-[#FAF6EF]'
                            "
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-[#1F1A17] font-bold">{{ promo.name }} ({{ promo.code }})</span>
                                <span class="px-2 py-0.5 rounded bg-[#A9552F] text-white text-[10px] font-bold uppercase whitespace-nowrap shrink-0">
                                    {{ promo.rule_label }}
                                </span>
                            </div>
                            <div v-if="promo.description" class="text-[#6F6259] mt-0.5">{{ promo.description }}</div>
                        </button>

                        <button
                            v-for="voucher in activeVouchers"
                            :key="'voucher-' + voucher.id"
                            type="button"
                            @click="selectBenefit(null, voucher.id)"
                            class="w-full text-left p-3 rounded-xl border transition cursor-pointer"
                            :class="
                                selectedVoucherId === voucher.id
                                    ? 'border-[#1F7A4C] bg-[#DCFCE7]/50 font-bold'
                                    : 'border-[#E6DED2] hover:bg-[#FAF6EF]'
                            "
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-[#1F1A17] font-bold">Voucher Reward: {{ voucher.reward_name }}</span>
                                <span class="font-mono text-[11px] font-bold text-[#166534] whitespace-nowrap shrink-0">
                                    {{ voucher.voucher_code }}
                                </span>
                            </div>
                        </button>
                    </div>
                </div>

                <div
                    v-else
                    class="bg-[#F2ECE1] rounded-2xl border border-[#E6DED2] p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                >
                    <div class="text-xs text-[#3B2A20]">
                        <strong>Pesan sebagai Tamu (Guest).</strong> Masuk atau daftar Member untuk mendapatkan poin loyalti & memakai promo khusus.
                    </div>
                    <a
                        :href="routes.login"
                        class="shrink-0 min-h-[42px] inline-flex items-center justify-center px-4 py-2 rounded-xl bg-[#3B2A20] text-[#FAF6EF] text-xs font-bold hover:bg-[#2A1E17] transition"
                    >
                        Masuk Member
                    </a>
                </div>

                <!-- Main Checkout Form -->
                <form
                    id="checkoutForm"
                    method="POST"
                    :action="routes.checkoutStore"
                    @submit="handleSubmit"
                    class="space-y-4"
                >
                    <input type="hidden" name="_token" :value="csrfToken" />
                    <input type="hidden" name="client_request_id" :value="clientRequestId" />
                    <input v-if="selectedPromoId" type="hidden" name="promotion_id" :value="selectedPromoId" />
                    <input v-if="selectedVoucherId" type="hidden" name="reward_redemption_id" :value="selectedVoucherId" />

                    <div class="bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm space-y-4">
                        <h2 class="text-sm font-extrabold text-[#1F1A17]">1. Informasi Pemesan & Meja</h2>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#6F6259] mb-1">
                                Nomor Meja (Otomatis dari QR Meja)
                            </label>
                            <input
                                type="text"
                                :value="table.label + ' (Nomor ' + table.number + ')'"
                                readonly
                                class="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl border border-[#E6DED2] bg-[#F2ECE1] text-sm font-bold text-[#3B2A20] cursor-not-allowed"
                            />
                        </div>

                        <div>
                            <label for="customer_name" class="block text-xs font-bold uppercase tracking-wider text-[#3B2A20] mb-1">
                                Nama Pemesan *
                            </label>
                            <input
                                id="customer_name"
                                v-model="form.customer_name"
                                name="customer_name"
                                type="text"
                                required
                                minlength="2"
                                maxlength="80"
                                autocomplete="name"
                                placeholder="Masukkan nama Anda"
                                class="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-sm focus:outline-none focus:ring-2 focus:ring-[#A9552F]"
                            />
                        </div>

                        <div>
                            <label for="customer_email" class="block text-xs font-bold uppercase tracking-wider text-[#3B2A20] mb-1">
                                Alamat Email (Untuk Pengiriman Invoice Digital) *
                            </label>
                            <input
                                id="customer_email"
                                v-model="form.customer_email"
                                name="customer_email"
                                type="email"
                                required
                                maxlength="120"
                                autocomplete="email"
                                placeholder="nama@email.com"
                                class="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-sm focus:outline-none focus:ring-2 focus:ring-[#A9552F]"
                            />
                        </div>

                        <div>
                            <label for="customer_phone" class="block text-xs font-bold uppercase tracking-wider text-[#3B2A20] mb-1">
                                Nomor WhatsApp (Opsional)
                            </label>
                            <input
                                id="customer_phone"
                                v-model="form.customer_phone"
                                name="customer_phone"
                                type="tel"
                                maxlength="30"
                                autocomplete="tel"
                                placeholder="0812xxxxxxxx"
                                class="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-sm focus:outline-none focus:ring-2 focus:ring-[#A9552F]"
                            />
                        </div>
                    </div>

                    <!-- Payment Method Choice -->
                    <div class="bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm space-y-3">
                        <h2 class="text-sm font-extrabold text-[#1F1A17]">2. Pilih Metode Pembayaran</h2>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label
                                class="flex items-start gap-3 p-3.5 rounded-xl border cursor-pointer transition"
                                :class="
                                    form.payment_method === 'qris'
                                        ? 'border-[#3B2A20] bg-[#F2ECE1]/70 ring-1 ring-[#3B2A20]/20'
                                        : 'border-[#D6CBBC] bg-[#FAF6EF] hover:border-[#3B2A20]'
                                "
                            >
                                <input
                                    v-model="form.payment_method"
                                    type="radio"
                                    name="payment_method"
                                    value="qris"
                                    class="mt-1 accent-[#3B2A20] shrink-0"
                                />
                                <div>
                                    <div class="text-sm font-extrabold text-[#1F1A17]">QRIS Digital</div>
                                    <div class="text-xs text-[#6F6259]">Pindai kode QRIS dan verifikasi otomatis.</div>
                                </div>
                            </label>

                            <label
                                class="flex items-start gap-3 p-3.5 rounded-xl border cursor-pointer transition"
                                :class="
                                    form.payment_method === 'tunai'
                                        ? 'border-[#3B2A20] bg-[#F2ECE1]/70 ring-1 ring-[#3B2A20]/20'
                                        : 'border-[#D6CBBC] bg-[#FAF6EF] hover:border-[#3B2A20]'
                                "
                            >
                                <input
                                    v-model="form.payment_method"
                                    type="radio"
                                    name="payment_method"
                                    value="tunai"
                                    class="mt-1 accent-[#3B2A20] shrink-0"
                                />
                                <div>
                                    <div class="text-sm font-extrabold text-[#1F1A17]">Tunai di Kasir</div>
                                    <div class="text-xs text-[#6F6259]">Bayar tunai langsung di meja Kasir 774 HUB.</div>
                                </div>
                            </label>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Sticky Order Summary -->
            <div class="lg:col-span-5 lg:sticky lg:top-24 bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm space-y-2.5">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <h2 class="text-sm font-extrabold text-[#1F1A17]">3. Ringkasan Pembayaran</h2>
                    <span v-if="loadingPreview" class="text-[11px] font-bold text-[#A9552F] animate-pulse">Menghitung...</span>
                </div>

                <div class="divide-y divide-[#F2ECE1] text-xs mb-2">
                    <div v-for="(item, idx) in pricing.items" :key="idx" class="py-2 flex justify-between gap-3">
                        <div class="min-w-0">
                            <span class="font-bold text-[#1F1A17] break-words">{{ item.quantity }}x {{ item.product_name }}</span>
                            <div v-if="item.note" class="text-[#A9552F] break-words">Catatan: "{{ item.note }}"</div>
                        </div>
                        <span class="font-bold tabular-nums whitespace-nowrap shrink-0">{{ formatRupiah(item.line_total) }}</span>
                    </div>
                </div>

                <div class="flex justify-between gap-2 text-sm text-[#6F6259]">
                    <span>Subtotal</span>
                    <span class="font-bold text-[#1F1A17] tabular-nums whitespace-nowrap">{{ formatRupiah(pricing.subtotal) }}</span>
                </div>

                <div v-if="pricing.discount_amount > 0" class="flex justify-between gap-2 text-sm text-[#1F7A4C]">
                    <span>Potongan Promo / Voucher</span>
                    <span class="font-bold tabular-nums whitespace-nowrap">-{{ formatRupiah(pricing.discount_amount) }}</span>
                </div>

                <div v-if="pricing.bonus_points > 0" class="flex justify-between gap-2 text-sm text-[#A9552F]">
                    <span>Bonus Poin Promo</span>
                    <span class="font-bold tabular-nums whitespace-nowrap">+{{ Number(pricing.bonus_points).toLocaleString('id-ID') }} Poin</span>
                </div>

                <div v-if="pricing.tax_rate > 0" class="flex justify-between gap-2 text-sm text-[#6F6259]">
                    <span>Pajak ({{ taxRateFormatted }}%)</span>
                    <span class="font-bold text-[#1F1A17] tabular-nums whitespace-nowrap">{{ formatRupiah(pricing.tax_amount) }}</span>
                </div>

                <div class="pt-2.5 border-t border-[#E6DED2] flex justify-between gap-2 text-lg font-extrabold text-[#1F1A17]">
                    <span>Total Tagihan</span>
                    <span class="tabular-nums text-[#3B2A20] whitespace-nowrap">{{ formatRupiah(pricing.total_amount) }}</span>
                </div>

                <div class="pt-3">
                    <button
                        type="submit"
                        form="checkoutForm"
                        :disabled="submitting || loadingPreview"
                        class="w-full min-h-[50px] rounded-xl bg-[#3B2A20] text-[#FAF6EF] text-sm font-extrabold hover:bg-[#2A1E17] transition cursor-pointer disabled:opacity-60"
                    >
                        {{ submitting ? 'Memproses Pesanan...' : 'Buat Pesanan & Lanjut ke Pembayaran →' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
