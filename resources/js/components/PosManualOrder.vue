<script setup>
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({
    categories: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    tables: { type: Array, default: () => [] },
    members: { type: Array, default: () => [] },
    taxRate: { type: Number, default: 0 },
    clientRequestId: { type: String, required: true },
    csrfToken: { type: String, required: true },
    storeUrl: { type: String, required: true },
    initialForm: { type: Object, required: true },
    initialItems: { type: Array, default: () => [] },
});

const searchQuery = ref('');
const memberSearch = ref('');
const selectedCatId = ref('all');
const submitting = ref(false);

const form = reactive({
    table_id: props.initialForm.table_id ?? '',
    member_id: props.initialForm.member_id ?? '',
    customer_name: props.initialForm.customer_name ?? '',
    customer_email: props.initialForm.customer_email ?? '',
    customer_phone: props.initialForm.customer_phone ?? '',
    payment_method: props.initialForm.payment_method || 'tunai',
    confirm_cash_now: Boolean(props.initialForm.confirm_cash_now ?? true),
    cash_received: props.initialForm.cash_received ?? '',
});

const cashManuallyEdited = ref(form.cash_received !== '' && form.cash_received !== null);
const cartItems = ref(
    (props.initialItems || []).map((it) => ({
        id: Number(it.id),
        name: String(it.name),
        price: Number(it.price),
        quantity: Number(it.quantity || 1),
        note: String(it.note || ''),
    }))
);

const filteredCategories = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return props.categories
        .filter((cat) => selectedCatId.value === 'all' || cat.id === selectedCatId.value)
        .map((cat) => ({
            ...cat,
            items: props.products.filter((p) => {
                if (p.category_id !== cat.id) return false;
                if (!q) return true;
                return p.name.toLowerCase().includes(q) || cat.name.toLowerCase().includes(q);
            }),
        }))
        .filter((cat) => cat.items.length > 0);
});

const filteredMembers = computed(() => {
    const q = memberSearch.value.trim().toLowerCase();
    if (!q) return props.members;
    return props.members.filter((m) => {
        if (String(m.id) === String(form.member_id)) return true;
        return (
            String(m.member_code || '').toLowerCase().includes(q) ||
            String(m.name || '').toLowerCase().includes(q) ||
            String(m.email || '').toLowerCase().includes(q) ||
            String(m.phone || '').toLowerCase().includes(q)
        );
    });
});

const cartQtyMap = computed(() => {
    const map = {};
    cartItems.value.forEach((it) => {
        map[it.id] = it.quantity;
    });
    return map;
});

const subtotal = computed(() =>
    cartItems.value.reduce((sum, it) => sum + it.price * it.quantity, 0)
);

const taxAmount = computed(() =>
    props.taxRate > 0 ? Math.round(subtotal.value * (props.taxRate / 100)) : 0
);

const grandTotal = computed(() => subtotal.value + taxAmount.value);

const taxRateFormatted = computed(() => {
    const num = Number(props.taxRate || 0);
    return Number.isInteger(num) ? String(num) : num.toFixed(2).replace(/\.?0+$/, '');
});

const cashChange = computed(() => {
    const received = Number(form.cash_received);
    if (form.cash_received === '' || Number.isNaN(received) || grandTotal.value <= 0) {
        return null;
    }
    return received - grandTotal.value;
});

watch(grandTotal, (newTotal) => {
    if (!cashManuallyEdited.value) {
        form.cash_received = newTotal > 0 ? newTotal : '';
    }
});

function formatRupiah(amount) {
    return 'Rp' + Number(amount || 0).toLocaleString('id-ID');
}

function addItem(product) {
    if (!product.is_available) return;
    const existing = cartItems.value.find((it) => it.id === product.id);
    if (existing) {
        existing.quantity = Math.min(99, existing.quantity + 1);
    } else {
        cartItems.value.push({
            id: product.id,
            name: product.name,
            price: product.price,
            quantity: 1,
            note: '',
        });
    }
}

function updateQty(item, delta) {
    const next = item.quantity + delta;
    if (next <= 0) {
        removeItem(item.id);
    } else {
        item.quantity = Math.min(99, next);
    }
}

function removeItem(productId) {
    cartItems.value = cartItems.value.filter((it) => it.id !== productId);
}

function onMemberChange() {
    const m = props.members.find((row) => String(row.id) === String(form.member_id));
    if (m) {
        form.customer_name = m.name || '';
        form.customer_email = m.email || '';
        form.customer_phone = m.phone || '';
    } else {
        form.customer_name = '';
        form.customer_email = '';
        form.customer_phone = '';
    }
}

function setQuickCash(amount) {
    cashManuallyEdited.value = true;
    form.cash_received = amount;
}

function handleSubmit(e) {
    if (cartItems.value.length === 0 || submitting.value) {
        e.preventDefault();
        return;
    }
    submitting.value = true;
}
</script>

<template>
    <form method="POST" :action="storeUrl" @submit="handleSubmit">
        <input type="hidden" name="_token" :value="csrfToken" />
        <input type="hidden" name="client_request_id" :value="clientRequestId" />

        <div class="grid grid-cols-1 md:grid-cols-12 gap-5 items-start">
            <!-- Left Pane: Menu Selection Grid -->
            <div class="md:col-span-7 xl:col-span-8 bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#F2ECE1] pb-3">
                    <div>
                        <h2 class="text-base font-extrabold text-[#1F1A17]">Pilih Menu</h2>
                        <span class="text-xs text-[#6F6259]">Klik menu untuk langsung menambahkan ke keranjang kasir</span>
                    </div>
                    <div class="w-full sm:w-56">
                        <input
                            v-model="searchQuery"
                            type="search"
                            placeholder="Cari menu cepat..."
                            class="w-full min-h-[38px] px-3 py-1.5 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-xs focus:outline-none focus:ring-2 focus:ring-[#A9552F]"
                        />
                    </div>
                </div>

                <!-- Category Filter Pills -->
                <div class="flex items-center gap-1.5 overflow-x-auto pb-1 no-scrollbar">
                    <button
                        type="button"
                        @click="selectedCatId = 'all'"
                        class="px-3 py-1.5 rounded-full text-xs font-bold whitespace-nowrap transition shrink-0 cursor-pointer"
                        :class="
                            selectedCatId === 'all'
                                ? 'bg-[#3B2A20] text-[#FAF6EF]'
                                : 'bg-[#FAF6EF] border border-[#E6DED2] text-[#6F6259] hover:bg-[#F2ECE1]'
                        "
                    >
                        Semua
                    </button>
                    <button
                        v-for="cat in categories"
                        :key="cat.id"
                        type="button"
                        @click="selectedCatId = cat.id"
                        class="px-3 py-1.5 rounded-full text-xs font-bold whitespace-nowrap transition shrink-0 cursor-pointer"
                        :class="
                            selectedCatId === cat.id
                                ? 'bg-[#3B2A20] text-[#FAF6EF]'
                                : 'bg-[#FAF6EF] border border-[#E6DED2] text-[#6F6259] hover:bg-[#F2ECE1]'
                        "
                    >
                        {{ cat.name }}
                    </button>
                </div>

                <!-- Categories and Products -->
                <div v-if="filteredCategories.length === 0" class="py-10 text-center text-xs text-[#6F6259]">
                    Tidak ada menu yang cocok dengan pencarian "{{ searchQuery }}".
                </div>

                <div v-else class="space-y-4">
                    <div v-for="cat in filteredCategories" :key="cat.id">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-[#A9552F] mb-2">{{ cat.name }}</h3>
                        <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-2.5">
                            <button
                                v-for="p in cat.items"
                                :key="p.id"
                                type="button"
                                :disabled="!p.is_available"
                                @click="addItem(p)"
                                class="relative p-3 rounded-xl border text-left transition flex flex-col justify-between min-h-[82px]"
                                :class="
                                    p.is_available
                                        ? cartQtyMap[p.id]
                                            ? 'border-[#3B2A20] bg-[#FAF6EF] ring-1 ring-[#3B2A20]/20 cursor-pointer'
                                            : 'border-[#D6CBBC] bg-[#FAF6EF] hover:border-[#3B2A20] hover:bg-white cursor-pointer'
                                        : 'border-gray-200 bg-gray-100/80 opacity-60 cursor-not-allowed'
                                "
                            >
                                <span
                                    v-if="cartQtyMap[p.id]"
                                    class="absolute -top-2 -right-2 min-w-[22px] h-[22px] px-1.5 rounded-full bg-[#A9552F] text-white text-[11px] font-extrabold flex items-center justify-center shadow-xs tabular-nums"
                                >
                                    {{ cartQtyMap[p.id] }}
                                </span>

                                <div class="flex items-start gap-2">
                                    <img
                                        v-if="p.image_url"
                                        :src="p.image_url"
                                        :alt="p.name"
                                        class="w-9 h-9 rounded-lg object-cover border border-[#E6DED2] shrink-0"
                                    />
                                    <div class="font-bold text-xs text-[#1F1A17] line-clamp-2 leading-snug">
                                        {{ p.name }}
                                    </div>
                                </div>

                                <div class="flex items-center justify-between gap-1 mt-2">
                                    <span class="text-xs font-extrabold text-[#3B2A20] tabular-nums">{{ p.formatted_price }}</span>
                                    <span
                                        v-if="!p.is_available"
                                        class="px-1.5 py-0.5 rounded bg-red-100 text-red-700 text-[9px] font-extrabold uppercase"
                                    >
                                        Habis
                                    </span>
                                </div>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Pane: Customer & Order Cart -->
            <div class="md:col-span-5 xl:col-span-4 md:sticky md:top-20 space-y-4">
                <div class="bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm space-y-3">
                    <h2 class="text-sm font-extrabold text-[#1F1A17] border-b border-[#F2ECE1] pb-2">Informasi Meja & Pelanggan</h2>

                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[#6F6259] mb-1">Meja</label>
                        <select
                            v-model="form.table_id"
                            name="table_id"
                            class="w-full min-h-[42px] px-3 py-2 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-xs font-bold text-[#1F1A17]"
                        >
                            <option value="">Takeaway / Tanpa Meja</option>
                            <option v-for="t in tables" :key="t.id" :value="t.id">{{ t.label }}</option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="block text-[11px] font-bold uppercase text-[#6F6259]">Pilih Member (Opsional)</label>
                        <input
                            v-model="memberSearch"
                            type="search"
                            name="member_search"
                            placeholder="Cari member (nama / kode / email / HP)..."
                            class="w-full min-h-[38px] px-3 py-1.5 rounded-xl border border-[#D6CBBC] bg-white text-xs focus:outline-none focus:ring-2 focus:ring-[#A9552F]"
                        />
                        <select
                            v-model="form.member_id"
                            name="member_id"
                            @change="onMemberChange"
                            class="w-full min-h-[42px] px-3 py-2 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-xs"
                        >
                            <option value="">Pelanggan Tamu (Guest)</option>
                            <option v-for="m in filteredMembers" :key="m.id" :value="m.id">
                                {{ m.member_code }} — {{ m.name }} ({{ Number(m.points_balance).toLocaleString('id-ID') }} Poin)
                            </option>
                        </select>
                        <div v-if="memberSearch.trim() !== ''" class="text-[11px] text-[#6F6259]">
                            <span v-if="filteredMembers.length > 0">
                                Menampilkan {{ filteredMembers.length }} dari {{ members.length }} member.
                            </span>
                            <span v-else class="text-[#B91C1C] font-semibold">
                                Tidak ada member yang cocok dengan "{{ memberSearch.trim() }}".
                            </span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[#3B2A20] mb-1">Nama Pelanggan *</label>
                        <input
                            v-model="form.customer_name"
                            type="text"
                            name="customer_name"
                            required
                            maxlength="80"
                            placeholder="Nama pemesan"
                            class="w-full min-h-[42px] px-3 py-2 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-xs"
                        />
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[#3B2A20] mb-1">Email (Untuk Invoice)</label>
                        <input
                            v-model="form.customer_email"
                            type="email"
                            name="customer_email"
                            maxlength="120"
                            placeholder="nama@email.com"
                            class="w-full min-h-[42px] px-3 py-2 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-xs"
                        />
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[#3B2A20] mb-1">Nomor WhatsApp</label>
                        <input
                            v-model="form.customer_phone"
                            type="tel"
                            name="customer_phone"
                            maxlength="30"
                            placeholder="0812xxxxxxxx"
                            class="w-full min-h-[42px] px-3 py-2 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-xs"
                        />
                    </div>
                </div>

                <!-- Cart Panel -->
                <div class="bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm space-y-3">
                    <div class="flex items-center justify-between border-b border-[#F2ECE1] pb-2">
                        <h2 class="text-sm font-extrabold text-[#1F1A17]">Item Pesanan Kasir</h2>
                        <button
                            v-if="cartItems.length > 0"
                            type="button"
                            @click="cartItems = []"
                            class="text-[11px] font-bold text-[#B91C1C] hover:underline cursor-pointer"
                        >
                            Kosongkan
                        </button>
                    </div>

                    <div class="space-y-2 text-xs max-h-64 overflow-y-auto pr-0.5">
                        <p v-if="cartItems.length === 0" class="text-gray-400 text-center py-4">Belum ada item dipilih.</p>

                        <div
                            v-for="(item, idx) in cartItems"
                            :key="item.id"
                            class="p-2.5 rounded-xl bg-[#FAF6EF] border border-[#E6DED2] space-y-1.5"
                        >
                            <input type="hidden" :name="`items[${idx}][product_id]`" :value="item.id" />
                            <input type="hidden" :name="`items[${idx}][quantity]`" :value="item.quantity" />

                            <div class="flex items-center justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <div class="font-bold text-[#1F1A17] truncate">{{ item.name }}</div>
                                    <div class="text-[10px] text-[#6F6259] tabular-nums">
                                        {{ formatRupiah(item.price) }} × {{ item.quantity }} = {{ formatRupiah(item.price * item.quantity) }}
                                    </div>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <button
                                        type="button"
                                        @click="updateQty(item, -1)"
                                        class="w-7 h-7 rounded-lg border border-[#D6CBBC] bg-white text-[#3B2A20] font-extrabold hover:bg-[#F2ECE1] cursor-pointer"
                                    >
                                        −
                                    </button>
                                    <span class="w-6 text-center text-xs font-extrabold tabular-nums">{{ item.quantity }}</span>
                                    <button
                                        type="button"
                                        @click="updateQty(item, 1)"
                                        class="w-7 h-7 rounded-lg border border-[#D6CBBC] bg-white text-[#3B2A20] font-extrabold hover:bg-[#F2ECE1] cursor-pointer"
                                    >
                                        +
                                    </button>
                                    <button
                                        type="button"
                                        @click="removeItem(item.id)"
                                        aria-label="Hapus item"
                                        class="w-7 h-7 rounded-lg text-red-600 font-bold hover:bg-red-50 cursor-pointer"
                                    >
                                        ×
                                    </button>
                                </div>
                            </div>

                            <input
                                v-model="item.note"
                                type="text"
                                :name="`items[${idx}][note]`"
                                maxlength="200"
                                placeholder="Catatan dapur (opsional)..."
                                class="w-full px-2.5 py-1.5 rounded-lg border border-[#E6DED2] bg-white text-[11px]"
                            />
                        </div>
                    </div>

                    <div class="pt-3 border-t border-[#E6DED2] space-y-1.5 text-xs">
                        <div class="flex justify-between text-[#6F6259]">
                            <span>Subtotal:</span>
                            <span class="font-bold text-[#1F1A17] tabular-nums">{{ formatRupiah(subtotal) }}</span>
                        </div>
                        <div v-if="taxRate > 0" class="flex justify-between text-[#6F6259]">
                            <span>Pajak ({{ taxRateFormatted }}%):</span>
                            <span class="font-bold text-[#1F1A17] tabular-nums">{{ formatRupiah(taxAmount) }}</span>
                        </div>
                        <div class="pt-2 border-t border-[#E6DED2] flex justify-between text-base font-extrabold text-[#1F1A17]">
                            <span>Total:</span>
                            <span class="tabular-nums text-[#3B2A20]">{{ formatRupiah(grandTotal) }}</span>
                        </div>
                    </div>

                    <!-- Payment Method -->
                    <div class="pt-3 border-t border-[#E6DED2] space-y-2">
                        <label class="block text-[11px] font-bold uppercase text-[#3B2A20]">Metode Pembayaran</label>
                        <div class="grid grid-cols-2 gap-2 text-xs font-bold">
                            <label
                                class="min-h-[42px] p-2.5 rounded-xl border flex items-center gap-2 cursor-pointer transition"
                                :class="form.payment_method === 'tunai' ? 'border-[#3B2A20] bg-[#F2ECE1]' : 'border-[#D6CBBC] bg-[#FAF6EF]'"
                            >
                                <input v-model="form.payment_method" type="radio" name="payment_method" value="tunai" class="accent-[#3B2A20]" />
                                <span>Tunai</span>
                            </label>
                            <label
                                class="min-h-[42px] p-2.5 rounded-xl border flex items-center gap-2 cursor-pointer transition"
                                :class="form.payment_method === 'qris' ? 'border-[#3B2A20] bg-[#F2ECE1]' : 'border-[#D6CBBC] bg-[#FAF6EF]'"
                            >
                                <input v-model="form.payment_method" type="radio" name="payment_method" value="qris" class="accent-[#3B2A20]" />
                                <span>QRIS</span>
                            </label>
                        </div>

                        <div v-if="form.payment_method === 'tunai'" class="space-y-2 pt-2">
                            <label class="flex items-center gap-2 text-xs font-bold text-[#166534] cursor-pointer">
                                <input v-model="form.confirm_cash_now" type="checkbox" name="confirm_cash_now" value="1" class="rounded accent-[#1F7A4C]" />
                                <span>Konfirmasi LUNAS Tunai Sekarang</span>
                            </label>
                            <input
                                v-model="form.cash_received"
                                type="number"
                                name="cash_received"
                                min="0"
                                placeholder="Uang Tunai Diterima (Rp)"
                                @input="cashManuallyEdited = true"
                                class="w-full min-h-[42px] px-3 py-2 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-xs font-bold tabular-nums"
                            />
                            <div v-if="grandTotal > 0" class="flex flex-wrap gap-1.5">
                                <button
                                    type="button"
                                    @click="setQuickCash(grandTotal)"
                                    class="px-2.5 py-1 rounded-lg bg-[#F2ECE1] hover:bg-[#E6DED2] text-[11px] font-bold text-[#3B2A20] cursor-pointer"
                                >
                                    Uang Pas
                                </button>
                                <button
                                    type="button"
                                    @click="setQuickCash(50000)"
                                    class="px-2.5 py-1 rounded-lg bg-[#F2ECE1] hover:bg-[#E6DED2] text-[11px] font-bold text-[#3B2A20] cursor-pointer"
                                >
                                    Rp50.000
                                </button>
                                <button
                                    type="button"
                                    @click="setQuickCash(100000)"
                                    class="px-2.5 py-1 rounded-lg bg-[#F2ECE1] hover:bg-[#E6DED2] text-[11px] font-bold text-[#3B2A20] cursor-pointer"
                                >
                                    Rp100.000
                                </button>
                            </div>
                            <div
                                v-if="cashChange !== null"
                                class="text-[11px] font-bold"
                                :class="cashChange >= 0 ? 'text-[#166534]' : 'text-red-700'"
                            >
                                {{ cashChange >= 0 ? 'Kembalian: ' + formatRupiah(cashChange) : 'Kurang: ' + formatRupiah(Math.abs(cashChange)) }}
                            </div>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="cartItems.length === 0 || submitting"
                        class="w-full min-h-[46px] rounded-xl bg-[#3B2A20] text-[#FAF6EF] text-xs font-extrabold hover:bg-[#2A1E17] disabled:bg-gray-300 disabled:text-gray-500 disabled:cursor-not-allowed transition mt-3 cursor-pointer"
                    >
                        {{ submitting ? 'Memproses Pesanan...' : 'Proses Pesanan Manual' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</template>
