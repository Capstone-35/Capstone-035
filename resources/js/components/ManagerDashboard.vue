<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    initialPeriod: { type: String, default: 'bulanan' },
    initialDateFrom: { type: String, required: true },
    initialDateTo: { type: String, required: true },
    initialPeriodLabel: { type: String, required: true },
    initialSummary: { type: Object, required: true },
    initialBreakdown: { type: Array, default: () => [] },
    initialRfmDistribution: { type: Array, default: () => [] },
    initialTopProducts: { type: Array, default: () => [] },
    routes: { type: Object, required: true },
});

const period = ref(props.initialPeriod);
const dateFrom = ref(props.initialDateFrom);
const dateTo = ref(props.initialDateTo);
const periodLabel = ref(props.initialPeriodLabel);
const summary = ref({ ...props.initialSummary });
const breakdown = ref([...props.initialBreakdown]);
const rfmDistribution = ref([...props.initialRfmDistribution]);
const topProducts = ref([...props.initialTopProducts]);
const loading = ref(false);

const trendCanvasRef = ref(null);
let chartInstance = null;

function formatRupiah(amount) {
    return 'Rp' + Number(amount || 0).toLocaleString('id-ID');
}

function renderChart() {
    if (!trendCanvasRef.value || !window.Chart) return;
    if (chartInstance) {
        chartInstance.destroy();
        chartInstance = null;
    }

    const labels = breakdown.value.map((r) => r.period_label);
    const revenueData = breakdown.value.map((r) => Number(r.total_revenue || 0));

    chartInstance = new window.Chart(trendCanvasRef.value, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'Pendapatan Bersih (Rp)',
                    data: revenueData,
                    backgroundColor: '#3B2A20',
                    hoverBackgroundColor: '#A9552F',
                    borderRadius: 6,
                    maxBarThickness: 36,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: (v) => 'Rp' + Number(v).toLocaleString('id-ID'),
                        font: { size: 11 },
                    },
                    grid: { color: '#F2ECE1' },
                },
                x: {
                    ticks: { font: { size: 11 } },
                    grid: { display: false },
                },
            },
        },
    });
}

async function loadPeriod(targetPeriod, customFrom = null, customTo = null) {
    if (loading.value) return;
    loading.value = true;
    try {
        const params = { period: targetPeriod };
        if (targetPeriod === 'custom' && customFrom && customTo) {
            params.from = customFrom;
            params.to = customTo;
        }
        const { data } = await window.axios.get(props.routes.dashboard, { params });
        if (data?.ok) {
            period.value = data.period;
            dateFrom.value = data.dateFrom;
            dateTo.value = data.dateTo;
            periodLabel.value = data.periodLabel;
            summary.value = data.summary;
            breakdown.value = data.breakdown || [];
            rfmDistribution.value = data.rfmDistribution || [];
            topProducts.value = data.topProducts || [];
            await nextTick();
            renderChart();
        }
    } catch (e) {
        console.error('Failed to refresh Manager Dashboard', e);
    } finally {
        loading.value = false;
    }
}

onMounted(() => {
    renderChart();
});

onBeforeUnmount(() => {
    if (chartInstance) chartInstance.destroy();
});
</script>

<template>
    <div class="space-y-6" :class="{ 'opacity-70 transition-opacity': loading }">
        <!-- Period Selector (Live Vue Switcher) -->
        <div class="bg-white rounded-2xl border border-[#E6DED2] p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-bold uppercase text-[#6F6259] whitespace-nowrap">Periode:</span>
                <button
                    type="button"
                    @click="loadPeriod('harian')"
                    class="min-h-[38px] inline-flex items-center px-3 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition cursor-pointer"
                    :class="period === 'harian' ? 'bg-[#3B2A20] text-[#FAF6EF]' : 'bg-[#FAF6EF] text-[#6F6259] hover:bg-[#F2ECE1]'"
                >
                    Hari Ini
                </button>
                <button
                    type="button"
                    @click="loadPeriod('mingguan')"
                    class="min-h-[38px] inline-flex items-center px-3 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition cursor-pointer"
                    :class="period === 'mingguan' ? 'bg-[#3B2A20] text-[#FAF6EF]' : 'bg-[#FAF6EF] text-[#6F6259] hover:bg-[#F2ECE1]'"
                >
                    7 Hari Terakhir
                </button>
                <button
                    type="button"
                    @click="loadPeriod('bulanan')"
                    class="min-h-[38px] inline-flex items-center px-3 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition cursor-pointer"
                    :class="period === 'bulanan' ? 'bg-[#3B2A20] text-[#FAF6EF]' : 'bg-[#FAF6EF] text-[#6F6259] hover:bg-[#F2ECE1]'"
                >
                    30 Hari Terakhir
                </button>
                <span v-if="loading" class="text-xs font-bold text-[#A9552F] animate-pulse">Memuat...</span>
            </div>

            <form @submit.prevent="loadPeriod('custom', dateFrom, dateTo)" class="flex flex-wrap items-center gap-2 text-xs w-full sm:w-auto">
                <input v-model="dateFrom" type="date" required class="flex-1 sm:flex-none min-w-0 min-h-[38px] px-2.5 py-1.5 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF]" />
                <span class="text-[#6F6259]">s/d</span>
                <input v-model="dateTo" type="date" required class="flex-1 sm:flex-none min-w-0 min-h-[38px] px-2.5 py-1.5 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF]" />
                <button type="submit" class="min-h-[38px] px-4 py-1.5 rounded-xl bg-[#3B2A20] text-white font-bold shrink-0 hover:bg-[#2A1E17] cursor-pointer">
                    Filter
                </button>
            </form>
        </div>

        <!-- Core KPIs -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="rounded-2xl border p-4 sm:p-5 bg-[#3B2A20] text-[#FAF6EF] border-[#3B2A20] shadow-xs min-w-0 overflow-hidden">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#FAF6EF]/80 leading-snug">Total Pendapatan (Revenue)</span>
                    <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-[#A9552F] text-white leading-tight max-w-full break-words">{{ periodLabel }}</span>
                </div>
                <div class="mt-2 text-xl sm:text-2xl font-extrabold tabular-nums break-words">{{ formatRupiah(summary.total_revenue) }}</div>
                <div class="mt-1 text-xs text-[#FAF6EF]/75">Tunai & QRIS (Dibayar/Selesai)</div>
            </div>

            <div class="rounded-2xl border p-4 sm:p-5 bg-white text-[#1F1A17] border-[#E6DED2] shadow-xs min-w-0">
                <span class="text-xs font-bold uppercase tracking-wider text-[#6F6259]">Penjualan Kotor (Subtotal)</span>
                <div class="mt-2 text-xl sm:text-2xl font-extrabold tabular-nums break-words">{{ formatRupiah(summary.gross_sales) }}</div>
                <div class="mt-1 text-xs text-[#6F6259]">Diskon: {{ formatRupiah(summary.total_discount) }}</div>
            </div>

            <div class="rounded-2xl border p-4 sm:p-5 bg-white text-[#1F1A17] border-[#E6DED2] shadow-xs min-w-0">
                <span class="text-xs font-bold uppercase tracking-wider text-[#6F6259]">Transaksi Berhasil</span>
                <div class="mt-2 text-xl sm:text-2xl font-extrabold tabular-nums">{{ summary.tx_count }}</div>
                <div class="mt-1 text-xs text-[#6F6259]">Rata-rata: {{ formatRupiah(summary.aov) }} / order</div>
            </div>

            <div class="rounded-2xl border p-4 sm:p-5 bg-white text-[#1F1A17] border-[#E6DED2] shadow-xs min-w-0">
                <span class="text-xs font-bold uppercase tracking-wider text-[#6F6259]">Penggunaan Promo & Reward</span>
                <div class="mt-2 text-xl sm:text-2xl font-extrabold tabular-nums">{{ summary.promo_usage_count }}</div>
                <div class="mt-1 text-xs text-[#6F6259]">Repeat Orders: {{ summary.repeat_orders_count }} transaksi</div>
            </div>
        </div>

        <!-- Secondary Breakdown -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="p-4 rounded-2xl bg-white border border-[#E6DED2] min-w-0">
                <div class="text-xs uppercase font-bold text-[#6F6259]">Pendapatan Tunai (Kasir)</div>
                <div class="text-lg font-black text-[#1F1A17] mt-1 tabular-nums break-words">{{ formatRupiah(summary.tunai_revenue) }}</div>
                <div class="text-[11px] text-[#6F6259] mt-0.5">{{ summary.tunai_count }} Transaksi</div>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-[#E6DED2] min-w-0">
                <div class="text-xs uppercase font-bold text-[#6F6259]">Pendapatan QRIS</div>
                <div class="text-lg font-black text-[#1F1A17] mt-1 tabular-nums break-words">{{ formatRupiah(summary.qris_revenue) }}</div>
                <div class="text-[11px] text-[#6F6259] mt-0.5">{{ summary.qris_count }} Transaksi</div>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-[#E6DED2] min-w-0">
                <div class="text-xs uppercase font-bold text-[#6F6259]">Pelanggan Member vs Tamu</div>
                <div class="text-lg font-black text-[#1F1A17] mt-1 tabular-nums">{{ summary.member_orders_count }} / {{ summary.guest_orders_count }}</div>
                <div class="text-[11px] text-[#6F6259] mt-0.5">Order Member vs Guest</div>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-[#E6DED2] min-w-0">
                <div class="text-xs uppercase font-bold text-[#6F6259]">Rata-rata Waktu Sajian</div>
                <div class="text-lg font-black text-[#1F1A17] mt-1 tabular-nums">{{ summary.avg_prep_minutes }} Menit</div>
                <div class="text-[11px] text-[#6F6259] mt-0.5">Dibayar → Siap Diserahkan</div>
            </div>
        </div>

        <!-- Interactive Revenue Chart -->
        <div class="bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div>
                    <h2 class="text-sm sm:text-base font-extrabold text-[#1F1A17]">Grafik Tren Pendapatan Operasional</h2>
                    <p class="text-xs text-[#6F6259]">{{ periodLabel }}</p>
                </div>
                <a :href="routes.reports" class="text-xs font-bold text-[#A9552F] hover:underline">Buka Laporan Lengkap →</a>
            </div>
            <div class="h-56 sm:h-64 w-full">
                <canvas ref="trendCanvasRef"></canvas>
            </div>
        </div>

        <!-- RFM Segmentation & Top Products -->
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#F2ECE1] pb-3">
                    <div class="min-w-0">
                        <h2 class="text-base font-extrabold text-[#1F1A17]">Distribusi Segmen RFM Pelanggan</h2>
                        <p class="text-xs text-[#6F6259]">Hasil segmentasi otomatis berbasis skor Recency, Frequency, Monetary.</p>
                    </div>
                    <a :href="routes.rfm" class="min-h-[38px] inline-flex items-center px-3 py-1.5 rounded-xl bg-[#3B2A20] text-white text-xs font-bold whitespace-nowrap shrink-0">
                        Kelola RFM →
                    </a>
                </div>

                <p v-if="rfmDistribution.length === 0" class="text-xs text-[#6F6259] py-4 text-center">Belum ada analisis RFM tersimpan.</p>
                <div v-else class="space-y-2.5 text-xs">
                    <div
                        v-for="(seg, idx) in rfmDistribution"
                        :key="idx"
                        class="p-3 rounded-xl bg-[#FAF6EF] border border-[#E6DED2] flex items-center justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <span class="font-extrabold text-sm text-[#1F1A17] break-words">{{ seg.segment_name }}</span>
                            <div class="text-[#6F6259] tabular-nums">Total Belanja: {{ formatRupiah(seg.total_monetary) }}</div>
                        </div>
                        <span class="px-3 py-1 rounded-full bg-[#A9552F] text-white font-extrabold text-xs tabular-nums whitespace-nowrap shrink-0">
                            {{ seg.member_count }} Member
                        </span>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#F2ECE1] pb-3">
                    <div class="min-w-0">
                        <h2 class="text-base font-extrabold text-[#1F1A17]">Menu Terlaris (Top Selling)</h2>
                        <p class="text-xs text-[#6F6259]">Berdasarkan volume porsi terjual pada periode ini.</p>
                    </div>
                    <a :href="routes.reports" class="text-xs font-bold text-[#A9552F] hover:underline whitespace-nowrap shrink-0">
                        Laporan Lengkap →
                    </a>
                </div>

                <p v-if="topProducts.length === 0" class="text-xs text-[#6F6259] py-4 text-center">Belum ada data penjualan pada periode ini.</p>
                <div v-else class="divide-y divide-[#F2ECE1] text-xs">
                    <div v-for="(prod, idx) in topProducts" :key="idx" class="py-2.5 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="w-6 h-6 rounded-full bg-[#F2ECE1] text-[#3B2A20] flex items-center justify-center font-extrabold text-xs shrink-0">
                                {{ idx + 1 }}
                            </span>
                            <div class="min-w-0">
                                <div class="font-bold text-[#1F1A17] break-words">{{ prod.product_name }}</div>
                                <div class="text-[#6F6259] tabular-nums">Penjualan: {{ formatRupiah(prod.total_sales) }}</div>
                            </div>
                        </div>
                        <div class="font-black text-sm text-[#3B2A20] tabular-nums whitespace-nowrap shrink-0">
                            {{ prod.total_qty }} Porsi
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
