<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

const props = defineProps({
    initialOrders: { type: Array, default: () => [] },
    feedUrl: { type: String, required: true },
    actionBaseUrl: { type: String, required: true },
});

const orders = ref([...props.initialOrders]);
const handoverCodes = reactive({});
const busyOrderNumber = ref(null);
const confirmReadyOrder = ref(null);
const toast = ref({ show: false, type: 'success', message: '' });
let toastTimer = null;
let pollTimer = null;
let pollInFlight = false;

const paidOrders = computed(() => orders.value.filter((o) => o.status === 'Dibayar'));
const processingOrders = computed(() => orders.value.filter((o) => o.status === 'Diproses'));
const readyOrders = computed(() => orders.value.filter((o) => o.status === 'Siap'));

function showToast(message, type = 'success') {
    toast.value = { show: true, type, message };
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toast.value.show = false;
    }, 3000);
}

function setLiveIndicator(online) {
    const box = document.getElementById('kds-live-indicator');
    const dot = document.getElementById('kds-live-dot');
    const text = document.getElementById('kds-live-text');
    if (!box || !dot || !text) return;
    if (online) {
        box.className =
            'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-emerald-950 border border-emerald-600 text-emerald-300 text-xs font-bold whitespace-nowrap';
        dot.className = 'w-2 h-2 rounded-full bg-emerald-400 animate-pulse shrink-0';
        text.textContent = 'Sinkron Aktif';
    } else {
        box.className =
            'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-red-950 border border-red-500 text-red-200 text-xs font-bold whitespace-nowrap';
        dot.className = 'w-2 h-2 rounded-full bg-red-400 shrink-0';
        text.textContent = 'Koneksi Terputus';
    }
}

async function fetchFeed() {
    if (pollInFlight || document.hidden) return;
    pollInFlight = true;
    try {
        const { data } = await window.axios.get(props.feedUrl);
        setLiveIndicator(true);
        if (Array.isArray(data?.orders)) {
            orders.value = data.orders;
        }
    } catch {
        setLiveIndicator(false);
    } finally {
        pollInFlight = false;
    }
}

async function startOrder(order) {
    if (busyOrderNumber.value === order.order_number) return;
    busyOrderNumber.value = order.order_number;
    try {
        const { data } = await window.axios.post(
            `${props.actionBaseUrl}/${encodeURIComponent(order.order_number)}/start`
        );
        showToast(data?.message || `Pesanan ${order.order_number} mulai diproses.`, 'success');
        await fetchFeed();
    } catch (err) {
        showToast(err?.response?.data?.message || 'Gagal memproses pesanan.', 'error');
    } finally {
        busyOrderNumber.value = null;
    }
}

async function confirmMarkReady() {
    const order = confirmReadyOrder.value;
    if (!order || busyOrderNumber.value === order.order_number) return;
    busyOrderNumber.value = order.order_number;
    try {
        const { data } = await window.axios.post(
            `${props.actionBaseUrl}/${encodeURIComponent(order.order_number)}/ready`,
            { quality_confirmed: 1 }
        );
        confirmReadyOrder.value = null;
        showToast(data?.message || `Pesanan ${order.order_number} ditandai Siap.`, 'success');
        await fetchFeed();
    } catch (err) {
        showToast(err?.response?.data?.message || 'Gagal menandai pesanan siap.', 'error');
    } finally {
        busyOrderNumber.value = null;
    }
}

async function submitHandover(order) {
    const code = String(handoverCodes[order.order_number] || '').trim().toUpperCase();
    if (!code) {
        showToast('Masukkan 4 karakter kode pesanan terlebih dahulu.', 'error');
        return;
    }
    if (busyOrderNumber.value === order.order_number) return;
    busyOrderNumber.value = order.order_number;
    try {
        const { data } = await window.axios.post(
            `${props.actionBaseUrl}/${encodeURIComponent(order.order_number)}/handover`,
            { order_code: code }
        );
        delete handoverCodes[order.order_number];
        showToast(data?.message || `Pesanan ${order.order_number} selesai diserahkan.`, 'success');
        await fetchFeed();
    } catch (err) {
        showToast(err?.response?.data?.message || 'Kode pesanan tidak cocok.', 'error');
    } finally {
        busyOrderNumber.value = null;
    }
}

function handleKeydown(e) {
    if (e.key === 'Escape' && confirmReadyOrder.value && !busyOrderNumber.value) {
        confirmReadyOrder.value = null;
    }
}

onMounted(() => {
    pollTimer = setInterval(fetchFeed, 3000);
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    if (pollTimer) clearInterval(pollTimer);
    if (toastTimer) clearTimeout(toastTimer);
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div>
        <!-- Dark-mode Live Toast -->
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
                class="fixed top-20 right-4 left-4 sm:left-auto sm:max-w-md z-50 px-4 py-3 rounded-2xl shadow-xl border text-xs sm:text-sm font-bold"
                :class="
                    toast.type === 'error'
                        ? 'bg-red-950 border-red-500 text-red-100'
                        : 'bg-emerald-950 border-emerald-500 text-emerald-100'
                "
            >
                {{ toast.message }}
            </div>
        </transition>

        <!-- Top Status Counts -->
        <div class="mb-4 grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
            <div class="p-3.5 rounded-2xl bg-blue-950/80 border border-blue-500/50 flex items-center justify-between gap-2 min-w-0">
                <div class="min-w-0">
                    <div class="text-xs uppercase font-extrabold text-blue-300 truncate">1. Pesanan Baru (Dibayar)</div>
                    <div class="text-2xl font-black text-white tabular-nums mt-0.5">{{ paidOrders.length }}</div>
                </div>
                <span class="w-3 h-3 rounded-full bg-blue-400 shrink-0"></span>
            </div>
            <div class="p-3.5 rounded-2xl bg-indigo-950/80 border border-indigo-500/50 flex items-center justify-between gap-2 min-w-0">
                <div class="min-w-0">
                    <div class="text-xs uppercase font-extrabold text-indigo-300 truncate">2. Sedang Diproses</div>
                    <div class="text-2xl font-black text-white tabular-nums mt-0.5">{{ processingOrders.length }}</div>
                </div>
                <span class="w-3 h-3 rounded-full bg-indigo-400 animate-ping shrink-0"></span>
            </div>
            <div class="p-3.5 rounded-2xl bg-teal-950/80 border border-teal-500/50 flex items-center justify-between gap-2 min-w-0">
                <div class="min-w-0">
                    <div class="text-xs uppercase font-extrabold text-teal-300 truncate">3. Siap Diserahkan</div>
                    <div class="text-2xl font-black text-white tabular-nums mt-0.5">{{ readyOrders.length }}</div>
                </div>
                <span class="w-3 h-3 rounded-full bg-teal-400 shrink-0"></span>
            </div>
        </div>

        <!-- 3-Column Real-Time KDS Board -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 lg:h-[calc(100vh-14.5rem)]">
            <!-- Column 1: Dibayar -->
            <div class="bg-[#261E1A] rounded-2xl border border-white/10 p-3.5 sm:p-4 flex flex-col min-h-[260px] lg:min-h-0">
                <h2 class="text-sm font-extrabold text-blue-300 uppercase tracking-wider mb-3 flex items-center justify-between gap-2 shrink-0">
                    <span>Pesanan Baru</span>
                    <span class="text-xs font-mono font-bold text-white/70">Dibayar</span>
                </h2>
                <div class="space-y-3 flex-1 overflow-y-auto pr-0.5">
                    <p v-if="paidOrders.length === 0" class="text-xs text-white/40 text-center py-10">Tidak ada pesanan baru.</p>
                    <div
                        v-for="order in paidOrders"
                        :key="order.order_number"
                        :data-order-number="order.order_number"
                        class="p-3.5 sm:p-4 rounded-xl bg-[#352A24] border border-blue-400/40 shadow-sm space-y-3"
                    >
                        <div class="flex items-start justify-between gap-2 border-b border-white/10 pb-2">
                            <div class="min-w-0 break-words">
                                <div class="font-mono text-base sm:text-lg font-black text-white">{{ order.short_number }}</div>
                                <div class="text-xs text-white/70">{{ order.table_label }} • <strong>{{ order.customer_name }}</strong></div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="px-2 py-0.5 rounded-md bg-white/10 text-blue-200 font-bold text-[11px] uppercase inline-block">
                                    {{ order.source }}
                                </span>
                                <div class="text-[11px] text-white/60 font-mono mt-1">{{ order.paid_at }}</div>
                            </div>
                        </div>

                        <div class="space-y-1.5 text-xs text-[#FAF6EF]">
                            <template v-for="(it, i) in order.items" :key="i">
                                <div class="font-bold">{{ it.quantity }}x {{ it.product_name }}</div>
                                <div v-if="it.note" class="text-[11px] text-amber-300 bg-black/30 px-2 py-0.5 rounded font-medium break-words">
                                    Catatan: "{{ it.note }}"
                                </div>
                            </template>
                        </div>

                        <button
                            type="button"
                            :disabled="busyOrderNumber === order.order_number"
                            @click="startOrder(order)"
                            class="w-full min-h-[44px] rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-black text-xs uppercase tracking-wider transition cursor-pointer disabled:opacity-60"
                        >
                            {{ busyOrderNumber === order.order_number ? 'Memproses...' : 'Mulai Proses Dapur →' }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Column 2: Diproses -->
            <div class="bg-[#261E1A] rounded-2xl border border-white/10 p-3.5 sm:p-4 flex flex-col min-h-[260px] lg:min-h-0">
                <h2 class="text-sm font-extrabold text-indigo-300 uppercase tracking-wider mb-3 flex items-center justify-between gap-2 shrink-0">
                    <span>Sedang Dikerjakan</span>
                    <span class="text-xs font-mono font-bold text-white/70">Diproses</span>
                </h2>
                <div class="space-y-3 flex-1 overflow-y-auto pr-0.5">
                    <p v-if="processingOrders.length === 0" class="text-xs text-white/40 text-center py-10">Tidak ada pesanan sedang diproses.</p>
                    <div
                        v-for="order in processingOrders"
                        :key="order.order_number"
                        :data-order-number="order.order_number"
                        class="p-3.5 sm:p-4 rounded-xl bg-[#352A24] border border-indigo-400/50 shadow-sm space-y-3"
                    >
                        <div class="flex items-start justify-between gap-2 border-b border-white/10 pb-2">
                            <div class="min-w-0 break-words">
                                <div class="font-mono text-base sm:text-lg font-black text-white">{{ order.short_number }}</div>
                                <div class="text-xs text-white/70">{{ order.table_label }} • <strong>{{ order.customer_name }}</strong></div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="px-2 py-0.5 rounded-md bg-white/10 text-indigo-200 font-bold text-[11px] uppercase inline-block">
                                    {{ order.source }}
                                </span>
                                <div class="text-[11px] text-indigo-300 font-mono mt-1">Mulai: {{ order.processing_at }}</div>
                            </div>
                        </div>

                        <div class="space-y-1.5 text-xs text-[#FAF6EF]">
                            <template v-for="(it, i) in order.items" :key="i">
                                <div class="font-bold">{{ it.quantity }}x {{ it.product_name }}</div>
                                <div v-if="it.note" class="text-[11px] text-amber-300 bg-black/30 px-2 py-0.5 rounded font-medium break-words">
                                    Catatan: "{{ it.note }}"
                                </div>
                            </template>
                        </div>

                        <button
                            type="button"
                            :disabled="busyOrderNumber === order.order_number"
                            @click="confirmReadyOrder = order"
                            class="w-full min-h-[44px] rounded-xl bg-teal-600 hover:bg-teal-500 text-white font-black text-xs uppercase tracking-wider transition cursor-pointer disabled:opacity-60"
                        >
                            Tandai Siap (Verifikasi Sesuai) →
                        </button>
                    </div>
                </div>
            </div>

            <!-- Column 3: Siap -->
            <div class="bg-[#261E1A] rounded-2xl border border-white/10 p-3.5 sm:p-4 flex flex-col min-h-[260px] lg:min-h-0">
                <h2 class="text-sm font-extrabold text-teal-300 uppercase tracking-wider mb-3 flex items-center justify-between gap-2 shrink-0">
                    <span>Siap Diserahkan</span>
                    <span class="text-xs font-mono font-bold text-white/70">Siap</span>
                </h2>
                <div class="space-y-3 flex-1 overflow-y-auto pr-0.5">
                    <p v-if="readyOrders.length === 0" class="text-xs text-white/40 text-center py-10">Belum ada pesanan yang siap diserahkan.</p>
                    <div
                        v-for="order in readyOrders"
                        :key="order.order_number"
                        :data-order-number="order.order_number"
                        class="p-3.5 sm:p-4 rounded-xl bg-[#352A24] border border-teal-400/50 shadow-sm space-y-3"
                    >
                        <div class="flex items-start justify-between gap-2 border-b border-white/10 pb-2">
                            <div class="min-w-0 break-words">
                                <div class="font-mono text-base sm:text-lg font-black text-white">{{ order.short_number }}</div>
                                <div class="text-xs text-white/70">{{ order.table_label }} • <strong>{{ order.customer_name }}</strong></div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="px-2 py-0.5 rounded-md bg-white/10 text-teal-200 font-bold text-[11px] uppercase inline-block">
                                    {{ order.source }}
                                </span>
                                <div class="text-[11px] text-teal-300 font-mono mt-1">Siap: {{ order.ready_at }}</div>
                            </div>
                        </div>

                        <div class="space-y-1 text-xs text-white/85">
                            <template v-for="(it, i) in order.items" :key="i">
                                <div class="font-semibold">{{ it.quantity }}x {{ it.product_name }}</div>
                                <div v-if="it.note" class="text-[11px] text-amber-300 bg-black/30 px-2 py-0.5 rounded font-medium break-words">
                                    Catatan: "{{ it.note }}"
                                </div>
                            </template>
                        </div>

                        <form @submit.prevent="submitHandover(order)" class="pt-2 flex flex-wrap items-center gap-2">
                            <input
                                v-model="handoverCodes[order.order_number]"
                                type="text"
                                placeholder="Kode 4 Char"
                                maxlength="8"
                                required
                                class="w-28 flex-1 sm:flex-none min-w-0 min-h-[44px] px-2.5 py-1 rounded-xl bg-black/40 border border-white/20 text-white font-mono font-black text-center text-xs uppercase focus:outline-none focus:border-emerald-400"
                            />
                            <button
                                type="submit"
                                :disabled="busyOrderNumber === order.order_number"
                                class="flex-1 min-w-[110px] min-h-[44px] px-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs uppercase tracking-wider transition cursor-pointer disabled:opacity-60"
                            >
                                {{ busyOrderNumber === order.order_number ? '...' : 'Serahkan' }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- D11 Quality Confirmation Modal -->
        <div
            v-if="confirmReadyOrder"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            @click.self="confirmReadyOrder = null"
        >
            <div class="w-full max-w-sm bg-[#2C221D] border border-white/15 rounded-2xl p-5 shadow-2xl space-y-4 text-[#FAF6EF]">
                <div>
                    <div class="text-xs font-extrabold uppercase tracking-wider text-teal-300">Verifikasi Kualitas Dapur</div>
                    <h3 class="text-lg font-black mt-1">Pesanan {{ confirmReadyOrder.short_number }} sudah sesuai?</h3>
                    <p class="text-xs text-white/70 mt-1">
                        Pastikan seluruh item dan catatan khusus pelanggan sudah diperiksa sebelum menandai pesanan siap diserahkan.
                    </p>
                </div>

                <div class="p-3 rounded-xl bg-black/30 space-y-1 text-xs">
                    <div v-for="(it, i) in confirmReadyOrder.items" :key="i" class="font-bold">
                        {{ it.quantity }}x {{ it.product_name }}
                        <span v-if="it.note" class="text-amber-300 font-normal">({{ it.note }})</span>
                    </div>
                </div>

                <div class="flex gap-2 pt-1">
                    <button
                        type="button"
                        @click="confirmReadyOrder = null"
                        class="flex-1 min-h-[44px] rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        :disabled="busyOrderNumber === confirmReadyOrder.order_number"
                        @click="confirmMarkReady"
                        class="flex-1 min-h-[44px] rounded-xl bg-teal-600 hover:bg-teal-500 text-white text-xs font-black cursor-pointer disabled:opacity-60"
                    >
                        Ya, Tandai Siap
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
