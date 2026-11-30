<script setup>
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    initialCart: { type: Object, required: true },
    hasTable: { type: Boolean, default: false },
    tableLabel: { type: String, default: null },
    logoUrl: { type: String, required: true },
    routes: { type: Object, required: true },
});

const cart = ref({
    lines: props.initialCart.lines || [],
    item_count: Number(props.initialCart.item_count || 0),
    subtotal: Number(props.initialCart.subtotal || 0),
    tax_rate: Number(props.initialCart.tax_rate || 0),
    tax_amount: Number(props.initialCart.tax_amount || 0),
    total_amount: Number(props.initialCart.total_amount || 0),
    has_unavailable: Boolean(props.initialCart.has_unavailable),
});

const noteDrafts = reactive({});
const busyLineKey = ref(null);
const toast = ref({ show: false, type: 'success', message: '' });
let toastTimer = null;

function syncNoteDrafts(lines) {
    lines.forEach((l) => {
        noteDrafts[l.line_key] = l.note || '';
    });
}
syncNoteDrafts(cart.value.lines);

const taxRateFormatted = computed(() => {
    const num = Number(cart.value.tax_rate || 0);
    return Number.isInteger(num) ? String(num) : num.toFixed(2).replace(/\.?0+$/, '');
});

function formatRupiah(amount) {
    return 'Rp' + Number(amount || 0).toLocaleString('id-ID');
}

function showToast(message, type = 'success') {
    toast.value = { show: true, type, message };
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toast.value.show = false;
    }, 2400);
}

function syncHeaderBadge(count) {
    document.querySelectorAll('[data-cart-badge]').forEach((badge) => {
        badge.textContent = String(count);
        badge.classList.toggle('hidden', count <= 0);
    });
}

function applyCartData(data, message, type = 'success') {
    if (data?.cart_data) {
        cart.value = data.cart_data;
        syncNoteDrafts(cart.value.lines);
        syncHeaderBadge(cart.value.item_count);
    }
    if (message) {
        showToast(message, type);
    }
}

async function updateLine(line, newQty, noteValue = undefined) {
    if (busyLineKey.value === line.line_key) return;
    busyLineKey.value = line.line_key;

    try {
        const payload = { quantity: Math.max(0, Math.min(99, Number(newQty))) };
        if (noteValue !== undefined) {
            payload.note = noteValue;
        }
        const { data } = await window.axios.patch(
            `${props.routes.updateBase}/${encodeURIComponent(line.line_key)}`,
            payload
        );
        applyCartData(data, data?.message || 'Keranjang diperbarui.', 'success');
    } catch (err) {
        showToast(err?.response?.data?.message || 'Gagal memperbarui keranjang.', 'error');
    } finally {
        busyLineKey.value = null;
    }
}

async function removeLine(line) {
    if (busyLineKey.value === line.line_key) return;
    busyLineKey.value = line.line_key;

    try {
        const { data } = await window.axios.delete(
            `${props.routes.updateBase}/${encodeURIComponent(line.line_key)}`
        );
        applyCartData(data, data?.message || 'Item dihapus dari keranjang.', 'info');
    } catch (err) {
        showToast(err?.response?.data?.message || 'Gagal menghapus item.', 'error');
    } finally {
        busyLineKey.value = null;
    }
}
</script>

<template>
    <div class="max-w-5xl mx-auto space-y-4">
        <transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0 -translate-y-2"
            enter-to-class="opacity-100 translate-y-0"
            leave-active-class="transition ease-in duration-150"
            leave-from-class="opacity-100 translate-y-0"
            leave-to-class="opacity-0 -translate-y-2"
        >
            <div
                v-if="toast.show"
                role="status"
                class="fixed top-20 right-4 left-4 sm:left-auto sm:max-w-sm z-50 px-4 py-3 rounded-2xl shadow-lg border text-xs sm:text-sm font-bold"
                :class="
                    toast.type === 'error'
                        ? 'bg-[#FEE2E2] border-[#FCA5A5] text-[#991B1B]'
                        : 'bg-[#3B2A20] border-[#A9552F]/40 text-[#FAF6EF]'
                "
            >
                {{ toast.message }}
            </div>
        </transition>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg sm:text-xl font-extrabold text-[#1F1A17]">Keranjang Pesanan</h1>
            <a
                :href="routes.menu"
                class="min-h-[40px] inline-flex items-center px-3 rounded-xl bg-[#F2ECE1] text-xs font-bold text-[#A9552F] hover:bg-[#E6DED2] transition"
            >
                + Tambah Menu Lain
            </a>
        </div>

        <!-- Empty State -->
        <div
            v-if="cart.lines.length === 0"
            class="rounded-2xl border border-dashed border-[#D6CBBC] bg-[#FAF6EF] p-6 sm:p-8 text-center"
        >
            <img :src="logoUrl" alt="774 HUB" class="mx-auto w-12 h-12 rounded-full object-cover shadow-xs" />
            <h3 class="mt-3 text-base font-bold text-[#1F1A17]">Keranjang Anda Masih Kosong</h3>
            <p class="mt-1 text-sm text-[#6F6259] max-w-md mx-auto">
                Pilih kopi, minuman, atau camilan favorit Anda dari katalog menu 774 HUB.
            </p>
            <div class="mt-4">
                <a
                    :href="routes.menu"
                    class="inline-flex items-center justify-center min-h-[44px] px-5 py-2.5 rounded-xl bg-[#3B2A20] text-[#FAF6EF] text-sm font-semibold hover:bg-[#2A1E17] transition"
                >
                    Jelajahi Menu
                </a>
            </div>
        </div>

        <!-- Cart Content -->
        <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <div class="lg:col-span-7 xl:col-span-8 space-y-3">
                <div
                    v-for="line in cart.lines"
                    :key="line.line_key"
                    class="bg-white rounded-2xl border border-[#E6DED2] p-4 shadow-sm transition"
                    :class="{ 'opacity-65': busyLineKey === line.line_key }"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-3 min-w-0">
                            <img
                                v-if="line.image_url"
                                :src="line.image_url"
                                :alt="line.product_name"
                                class="w-14 h-14 sm:w-16 sm:h-16 rounded-xl object-cover border border-[#E6DED2] shrink-0"
                            />
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="font-extrabold text-sm text-[#1F1A17] break-words">{{ line.product_name }}</h2>
                                    <span
                                        v-if="!line.is_available"
                                        class="px-2 py-0.5 rounded-full bg-[#FEE2E2] text-[#991B1B] text-[10px] font-bold whitespace-nowrap shrink-0"
                                    >
                                        Baru Saja Habis
                                    </span>
                                </div>
                                <div class="text-xs text-[#6F6259] mt-0.5 tabular-nums">
                                    {{ formatRupiah(line.unit_price) }} / porsi
                                </div>
                                <div v-if="line.note" class="text-xs text-[#A9552F] font-medium mt-1 break-words">
                                    Catatan: "{{ line.note }}"
                                </div>
                            </div>
                        </div>

                        <div class="text-sm font-extrabold text-[#1F1A17] tabular-nums whitespace-nowrap shrink-0">
                            {{ formatRupiah(line.line_total) }}
                        </div>
                    </div>

                    <div class="mt-3 pt-3 border-t border-[#F2ECE1] flex flex-wrap items-center justify-between gap-2.5">
                        <!-- Instant Quantity Stepper -->
                        <div class="inline-flex items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                :disabled="busyLineKey === line.line_key"
                                @click="updateLine(line, line.quantity - 1)"
                                aria-label="Kurangi jumlah"
                                class="w-9 h-9 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-[#3B2A20] font-extrabold hover:bg-[#F2ECE1] transition cursor-pointer disabled:opacity-50"
                            >
                                −
                            </button>
                            <span class="w-8 text-center text-sm font-extrabold tabular-nums">{{ line.quantity }}</span>
                            <button
                                type="button"
                                :disabled="busyLineKey === line.line_key || line.quantity >= 99"
                                @click="updateLine(line, line.quantity + 1)"
                                aria-label="Tambah jumlah"
                                class="w-9 h-9 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-[#3B2A20] font-extrabold hover:bg-[#F2ECE1] transition cursor-pointer disabled:opacity-50"
                            >
                                +
                            </button>
                        </div>

                        <!-- Inline Note Input -->
                        <div class="flex items-center gap-1.5 flex-1 min-w-[160px]">
                            <input
                                v-model="noteDrafts[line.line_key]"
                                type="text"
                                maxlength="200"
                                placeholder="Tambah catatan..."
                                @keyup.enter="updateLine(line, line.quantity, noteDrafts[line.line_key])"
                                class="flex-1 min-w-0 min-h-[38px] px-2.5 py-1 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-xs focus:outline-none focus:ring-2 focus:ring-[#A9552F]"
                            />
                            <button
                                v-if="(noteDrafts[line.line_key] || '') !== (line.note || '')"
                                type="button"
                                :disabled="busyLineKey === line.line_key"
                                @click="updateLine(line, line.quantity, noteDrafts[line.line_key])"
                                class="min-h-[38px] px-3 rounded-xl bg-[#3B2A20] text-[#FAF6EF] text-xs font-bold hover:bg-[#2A1E17] transition shrink-0 cursor-pointer"
                            >
                                Simpan
                            </button>
                        </div>

                        <button
                            type="button"
                            :disabled="busyLineKey === line.line_key"
                            @click="removeLine(line)"
                            class="min-h-[38px] px-3 rounded-xl text-xs font-bold text-[#B91C1C] hover:bg-[#FEE2E2] transition shrink-0 cursor-pointer"
                        >
                            Hapus
                        </button>
                    </div>
                </div>
            </div>

            <!-- Summary Sidebar -->
            <div class="lg:col-span-5 xl:col-span-4 lg:sticky lg:top-24 bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm space-y-2.5">
                <h2 class="text-sm font-extrabold text-[#1F1A17] pb-2 border-b border-[#F2ECE1]">Ringkasan Keranjang</h2>
                <div class="flex justify-between gap-2 text-sm text-[#6F6259]">
                    <span>Subtotal ({{ cart.item_count }} item)</span>
                    <span class="font-bold text-[#1F1A17] tabular-nums whitespace-nowrap">{{ formatRupiah(cart.subtotal) }}</span>
                </div>
                <div v-if="cart.tax_rate > 0" class="flex justify-between gap-2 text-sm text-[#6F6259]">
                    <span>Estimasi Pajak ({{ taxRateFormatted }}%)</span>
                    <span class="font-bold text-[#1F1A17] tabular-nums whitespace-nowrap">{{ formatRupiah(cart.tax_amount) }}</span>
                </div>
                <div class="pt-2 border-t border-[#E6DED2] flex justify-between gap-2 text-base font-extrabold text-[#1F1A17]">
                    <span>Estimasi Total</span>
                    <span class="tabular-nums whitespace-nowrap">{{ formatRupiah(cart.total_amount) }}</span>
                </div>

                <div
                    v-if="!hasTable"
                    class="mt-3 p-3 rounded-xl bg-amber-50 border border-amber-300 text-xs text-amber-950 font-semibold"
                >
                    Silakan pilih atau pindai QR meja terlebih dahulu di halaman Menu sebelum melanjutkan ke Checkout.
                </div>

                <div
                    v-if="cart.has_unavailable"
                    class="mt-2 p-3 rounded-xl bg-[#FEE2E2] border border-[#FCA5A5] text-xs text-[#991B1B] font-semibold"
                >
                    Terdapat menu yang baru saja habis. Silakan hapus item bertanda habis terlebih dahulu.
                </div>

                <div class="pt-3">
                    <a
                        v-if="hasTable && !cart.has_unavailable"
                        :href="routes.checkout"
                        class="w-full min-h-[48px] flex items-center justify-center rounded-xl bg-[#3B2A20] text-[#FAF6EF] text-sm font-extrabold hover:bg-[#2A1E17] transition"
                    >
                        Lanjut ke Checkout →
                    </a>
                    <button
                        v-else
                        type="button"
                        disabled
                        class="w-full min-h-[48px] flex items-center justify-center rounded-xl bg-gray-200 text-gray-500 text-sm font-extrabold cursor-not-allowed"
                    >
                        Lanjut ke Checkout →
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
