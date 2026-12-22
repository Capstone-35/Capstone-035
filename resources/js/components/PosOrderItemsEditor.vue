<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    updateUrl: { type: String, required: true },
    csrfToken: { type: String, required: true },
    initialItems: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    taxRate: { type: Number, default: 0 },
    discountAmount: { type: Number, default: 0 },
    discountLabel: { type: String, default: '' },
    hasPromoOrReward: { type: Boolean, default: false },
});

function cloneInitialItems() {
    return (props.initialItems || []).map((it) => ({
        product_id: Number(it.product_id),
        product_name: String(it.product_name),
        unit_price: Number(it.unit_price),
        quantity: Math.max(1, Math.min(99, Number(it.quantity || 1))),
        note: String(it.note || ''),
    }));
}

const items = ref(cloneInitialItems());
const selectedProductId = ref(props.products.length > 0 ? String(props.products[0].id) : '');
const addQuantity = ref(1);
const feedbackMessage = ref('');
const feedbackType = ref('info'); // 'info' | 'warning'
const submitting = ref(false);

const initialSnapshot = JSON.stringify(cloneInitialItems());

const hasChanges = computed(() => JSON.stringify(items.value) !== initialSnapshot);

const subtotal = computed(() =>
    items.value.reduce((sum, it) => sum + Number(it.unit_price) * Number(it.quantity), 0)
);

const effectiveDiscount = computed(() =>
    Math.min(subtotal.value, Math.max(0, Number(props.discountAmount || 0)))
);

const netSubtotal = computed(() => Math.max(0, subtotal.value - effectiveDiscount.value));

const taxAmount = computed(() =>
    props.taxRate > 0 ? Math.round(netSubtotal.value * (props.taxRate / 100)) : 0
);

const grandTotal = computed(() => netSubtotal.value + taxAmount.value);

const taxRateFormatted = computed(() => {
    const num = Number(props.taxRate || 0);
    return Number.isInteger(num) ? String(num) : num.toFixed(2).replace(/\.?0+$/, '');
});

function formatRupiah(amount) {
    return 'Rp' + Number(amount || 0).toLocaleString('id-ID');
}

function setFeedback(message, type = 'info') {
    feedbackMessage.value = message;
    feedbackType.value = type;
}

function normalizeQty(item) {
    const parsed = parseInt(item.quantity, 10);
    if (Number.isNaN(parsed) || parsed < 1) {
        item.quantity = 1;
        setFeedback('Minimal kuantitas per item adalah 1.', 'warning');
    } else if (parsed > 99) {
        item.quantity = 99;
        setFeedback('Maksimal kuantitas per item adalah 99.', 'warning');
    } else {
        item.quantity = parsed;
    }
}

function adjustQty(index, delta) {
    const item = items.value[index];
    if (!item) return;

    const next = Number(item.quantity) + delta;
    if (next <= 0) {
        removeItem(index);
        return;
    }

    item.quantity = Math.min(99, next);
    feedbackMessage.value = '';
}

function removeItem(index) {
    if (items.value.length <= 1) {
        setFeedback(
            'Pesanan harus memiliki minimal 1 item. Gunakan tombol Batalkan Pesanan jika ingin membatalkan transaksi.',
            'warning'
        );
        return;
    }

    const removed = items.value[index];
    items.value.splice(index, 1);
    setFeedback(`Item "${removed.product_name}" dihapus dari daftar (klik Simpan Perubahan untuk menyimpan).`, 'info');
}

function addSelectedProduct() {
    const prod = props.products.find((p) => String(p.id) === String(selectedProductId.value));
    if (!prod) {
        setFeedback('Pilih menu yang tersedia terlebih dahulu.', 'warning');
        return;
    }

    const qty = Math.max(1, Math.min(99, parseInt(addQuantity.value, 10) || 1));
    const existing = items.value.find((it) => it.product_id === Number(prod.id));

    if (existing) {
        existing.quantity = Math.min(99, Number(existing.quantity) + qty);
        setFeedback(
            `Kuantitas "${prod.name}" diperbarui menjadi ${existing.quantity}x (klik Simpan Perubahan untuk menyimpan).`,
            'info'
        );
    } else {
        items.value.push({
            product_id: Number(prod.id),
            product_name: String(prod.name),
            unit_price: Number(prod.price),
            quantity: qty,
            note: '',
        });
        setFeedback(
            `Menu "${prod.name}" (${qty}x) ditambahkan (klik Simpan Perubahan untuk menyimpan).`,
            'info'
        );
    }

    addQuantity.value = 1;
}

function resetChanges() {
    items.value = cloneInitialItems();
    feedbackMessage.value = '';
}

function handleSubmit(e) {
    if (items.value.length === 0) {
        e.preventDefault();
        setFeedback('Pesanan harus memiliki minimal 1 item.', 'warning');
        return;
    }

    for (const item of items.value) {
        normalizeQty(item);
    }

    if (submitting.value) {
        e.preventDefault();
        return;
    }

    submitting.value = true;
}
</script>

<template>
    <form method="POST" :action="updateUrl" @submit="handleSubmit" class="space-y-4" data-pos-order-items-editor>
        <input type="hidden" name="_token" :value="csrfToken" />
        <input type="hidden" name="_method" value="PUT" />

        <!-- Add Product Control -->
        <div class="p-3 rounded-xl bg-[#FAF6EF] border border-[#E6DED2] space-y-2">
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#6F6259]">
                Tambah / Edit Item (Pra-Bayar — D8)
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select
                    v-model="selectedProductId"
                    aria-label="Pilih menu untuk ditambahkan"
                    data-testid="add-item-select"
                    class="flex-1 min-w-[180px] min-h-[40px] px-3 py-2 rounded-xl border border-[#D6CBBC] bg-white text-xs font-semibold text-[#1F1A17]"
                >
                    <option v-if="products.length === 0" value="">Tidak ada menu tersedia</option>
                    <option v-for="p in products" :key="p.id" :value="String(p.id)">
                        {{ p.name }} — {{ formatRupiah(p.price) }}
                    </option>
                </select>
                <input
                    v-model.number="addQuantity"
                    type="number"
                    min="1"
                    max="99"
                    aria-label="Jumlah item tambahan"
                    data-testid="add-item-qty"
                    class="w-20 min-h-[40px] px-2.5 py-2 rounded-xl border border-[#D6CBBC] bg-white text-xs font-bold text-center tabular-nums"
                />
                <button
                    type="button"
                    :disabled="products.length === 0"
                    @click="addSelectedProduct"
                    data-testid="add-item-btn"
                    class="min-h-[40px] px-3.5 py-2 rounded-xl bg-[#3B2A20] text-[#FAF6EF] text-xs font-extrabold hover:bg-[#2A1E17] transition whitespace-nowrap cursor-pointer disabled:opacity-50"
                >
                    + Tambah Item
                </button>
            </div>
        </div>

        <!-- Feedback Banner -->
        <div
            v-if="feedbackMessage"
            role="status"
            class="px-3 py-2 rounded-xl text-xs font-semibold border"
            :class="
                feedbackType === 'warning'
                    ? 'bg-amber-50 border-amber-300 text-amber-900'
                    : 'bg-[#FAF6EF] border-[#D6CBBC] text-[#3B2A20]'
            "
        >
            {{ feedbackMessage }}
        </div>

        <!-- Editable Items List -->
        <div class="divide-y divide-[#F2ECE1] text-xs">
            <div
                v-for="(item, idx) in items"
                :key="`${item.product_id}-${idx}`"
                class="py-3 space-y-2"
                data-testid="order-item-row"
            >
                <input type="hidden" :name="`items[${idx}][product_id]`" :value="item.product_id" />
                <input type="hidden" :name="`items[${idx}][quantity]`" :value="item.quantity" />
                <input type="hidden" :name="`items[${idx}][note]`" :value="item.note" />

                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 break-words">
                        <div class="font-bold text-sm text-[#1F1A17]">
                            {{ item.quantity }}x {{ item.product_name }}
                        </div>
                        <div class="text-[#6F6259]">
                            {{ formatRupiah(item.unit_price) }} / porsi
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <div class="inline-flex items-center gap-1">
                            <button
                                type="button"
                                @click="adjustQty(idx, -1)"
                                aria-label="Kurangi kuantitas"
                                data-testid="item-qty-dec"
                                class="w-8 h-8 rounded-lg border border-[#D6CBBC] bg-[#FAF6EF] text-[#3B2A20] font-extrabold hover:bg-[#F2ECE1] transition cursor-pointer"
                            >
                                −
                            </button>
                            <input
                                v-model.number="item.quantity"
                                type="number"
                                min="1"
                                max="99"
                                @change="normalizeQty(item)"
                                aria-label="Kuantitas item"
                                data-testid="item-qty-input"
                                class="w-14 h-8 px-1.5 rounded-lg border border-[#D6CBBC] bg-white text-center text-xs font-extrabold tabular-nums text-[#1F1A17]"
                            />
                            <button
                                type="button"
                                @click="adjustQty(idx, 1)"
                                aria-label="Tambah kuantitas"
                                data-testid="item-qty-inc"
                                class="w-8 h-8 rounded-lg border border-[#D6CBBC] bg-[#FAF6EF] text-[#3B2A20] font-extrabold hover:bg-[#F2ECE1] transition cursor-pointer"
                            >
                                +
                            </button>
                        </div>

                        <div class="min-w-[84px] text-right text-sm font-extrabold text-[#1F1A17] tabular-nums whitespace-nowrap">
                            {{ formatRupiah(item.unit_price * item.quantity) }}
                        </div>

                        <button
                            type="button"
                            @click="removeItem(idx)"
                            aria-label="Hapus item"
                            title="Hapus item"
                            data-testid="item-remove-btn"
                            class="w-8 h-8 rounded-lg text-xs font-extrabold text-[#B91C1C] hover:bg-[#FEE2E2] transition cursor-pointer"
                            :class="items.length <= 1 ? 'opacity-50' : ''"
                        >
                            ×
                        </button>
                    </div>
                </div>

                <div>
                    <input
                        v-model="item.note"
                        type="text"
                        maxlength="200"
                        placeholder="Catatan item (opsional, maks. 200 karakter)"
                        data-testid="item-note-input"
                        class="w-full px-2.5 py-1.5 rounded-lg border border-[#E6DED2] bg-[#FAF6EF] text-[11px] text-[#1F1A17] focus:outline-none focus:ring-1 focus:ring-[#A9552F]"
                    />
                </div>
            </div>
        </div>

        <!-- Totals Preview -->
        <div class="pt-3 border-t border-[#E6DED2] space-y-2 text-xs">
            <div class="flex justify-between gap-2 text-[#6F6259]">
                <span>Subtotal</span>
                <span class="font-bold text-[#1F1A17] tabular-nums whitespace-nowrap">{{ formatRupiah(subtotal) }}</span>
            </div>
            <div v-if="effectiveDiscount > 0" class="flex justify-between gap-2 text-[#1F7A4C]">
                <span>Potongan Diskon ({{ discountLabel || 'Promo/Reward' }})</span>
                <span class="font-bold tabular-nums whitespace-nowrap">-{{ formatRupiah(effectiveDiscount) }}</span>
            </div>
            <div v-if="taxRate > 0" class="flex justify-between gap-2 text-[#6F6259]">
                <span>Pajak ({{ taxRateFormatted }}%)</span>
                <span class="font-bold text-[#1F1A17] tabular-nums whitespace-nowrap">{{ formatRupiah(taxAmount) }}</span>
            </div>
            <div class="pt-2 border-t border-[#E6DED2] flex justify-between gap-2 text-base font-extrabold text-[#1F1A17]">
                <span>Total Pembayaran</span>
                <span class="tabular-nums text-[#3B2A20] whitespace-nowrap">{{ formatRupiah(grandTotal) }}</span>
            </div>
            <p v-if="hasPromoOrReward && hasChanges" class="text-[11px] text-[#6F6259]">
                Catatan: Potongan promo/voucher akan dihitung ulang otomatis oleh server saat perubahan disimpan.
            </p>
        </div>

        <!-- Save Bar -->
        <div class="pt-2 flex flex-wrap items-center justify-end gap-2">
            <button
                v-if="hasChanges"
                type="button"
                @click="resetChanges"
                class="min-h-[40px] px-3.5 py-2 rounded-xl border border-[#D6CBBC] bg-white text-xs font-bold text-[#6F6259] hover:bg-[#FAF6EF] transition cursor-pointer"
            >
                Batal Ubah
            </button>
            <button
                type="submit"
                :disabled="items.length === 0 || submitting"
                data-testid="save-order-items-btn"
                class="min-h-[40px] px-4 py-2 rounded-xl bg-[#A9552F] text-white text-xs font-extrabold hover:bg-[#8E4423] transition whitespace-nowrap cursor-pointer disabled:opacity-50"
            >
                {{ submitting ? 'Menyimpan...' : 'Simpan Perubahan Item' }}
            </button>
        </div>
    </form>
</template>
