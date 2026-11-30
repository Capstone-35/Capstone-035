<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    initialPeriod: { type: String, default: 'bulanan' },
    initialPeriodLabel: { type: String, required: true },
    initialSummary: { type: Object, required: true },
    initialBreakdown: { type: Array, default: () => [] },
    routes: { type: Object, required: true },
});

const period = ref(props.initialPeriod);
const periodLabel = ref(props.initialPeriodLabel);
const summary = ref({ ...props.initialSummary });
const breakdown = ref([...props.initialBreakdown]);
const chartMetric = ref('revenue'); // 'revenue' | 'transactions' | 'payment'
const loading = ref(false);

const canvasRef = ref(null);
let chartInstance = null;

function formatRupiah(amount) {
    return 'Rp' + Number(amount || 0).toLocaleString('id-ID');
}

function renderChart() {
    if (!canvasRef.value || !window.Chart) return;
    if (chartInstance) {
        chartInstance.destroy();
        chartInstance = null;
    }

    const labels = breakdown.value.map((b) => b.period_label);
    let datasets = [];

    if (chartMetric.value === 'revenue') {
        datasets = [
            {
                label: 'Pendapatan Bersih (Rp)',
                data: breakdown.value.map((b) => Number(b.total_revenue || 0)),
                borderColor: '#3B2A20',
                backgroundColor: 'rgba(59, 42, 32, 0.12)',
                fill: true,
                tension: 0.3,
                borderWidth: 2.5,
            },
        ];
    } else if (chartMetric.value === 'transactions') {
        datasets = [
            {
                label: 'Jumlah Transaksi',
                data: breakdown.value.map((b) => Number(b.tx_count || 0)),
                borderColor: '#A9552F',
                backgroundColor: 'rgba(169, 85, 47, 0.16)',
                fill: true,
                tension: 0.3,
                borderWidth: 2.5,
            },
        ];
    } else {
        datasets = [
            {
                label: 'Tunai (Rp)',
                data: breakdown.value.map((b) => Number(b.tunai_revenue || 0)),
                backgroundColor: '#3B2A20',
                borderRadius: 5,
            },
            {
                label: 'QRIS (Rp)',
                data: breakdown.value.map((b) => Number(b.qris_revenue || 0)),
                backgroundColor: '#1F7A4C',
                borderRadius: 5,
            },
        ];
    }

    chartInstance = new window.Chart(canvasRef.value, {
        type: chartMetric.value === 'payment' ? 'bar' : 'line',
        data: { labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: chartMetric.value === 'payment', position: 'top' },
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: (v) =>
                            chartMetric.value === 'transactions'
                                ? String(v)
                                : 'Rp' + Number(v).toLocaleString('id-ID'),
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

async function loadPeriod(targetPeriod) {
    if (loading.value) return;
    loading.value = true;
    try {
        const { data } = await window.axios.get(props.routes.dashboard, {
            params: { period: targetPeriod },
        });
        if (data?.ok) {
            period.value = data.period;
            periodLabel.value = data.periodLabel;
            summary.value = data.summary;
            breakdown.value = data.breakdown || [];
            await nextTick();
            renderChart();
        }
    } catch (e) {
        console.error('Failed to refresh Owner Dashboard', e);
    } finally {
        loading.value = false;
    }
}

watch(chartMetric, () => {
    renderChart();
});

onMounted(() => {
    renderChart();
});

onBeforeUnmount(() => {
    if (chartInstance) chartInstance.destroy();
});
</script>

<template>
    <div class="space-y-6" :class="{ 'opacity-70 transition-opacity': loading }">
        <!-- Period Filter (Live Vue Switcher) -->
        <div class="bg-white rounded-2xl border border-[#E6DED2] p-4 shadow-sm flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-bold uppercase text-[#6F6259] whitespace-nowrap">Periode:</span>
                <button
                    type="button"
                    @click="loadPeriod('harian')"
                    class="min-h-[38px] inline-flex items-center px-3.5 py-1.5 rounded-xl font-bold whitespace-nowrap transition cursor-pointer"
                    :class="period === 'harian' ? 'bg-[#3B2A20] text-[#FAF6EF]' : 'bg-[#FAF6EF] text-[#6F6259] hover:bg-[#F2ECE1]'"
                >
                    Hari Ini
                </button>
                <button
                    type="button"
                    @click="loadPeriod('mingguan')"
                    class="min-h-[38px] inline-flex items-center px-3.5 py-1.5 rounded-xl font-bold whitespace-nowrap transition cursor-pointer"
                    :class="period === 'mingguan' ? 'bg-[#3B2A20] text-[#FAF6EF]' : 'bg-[#FAF6EF] text-[#6F6259] hover:bg-[#F2ECE1]'"
                >
                    Mingguan (7 Hari)
                </button>
                <button
                    type="button"
                    @click="loadPeriod('bulanan')"
                    class="min-h-[38px] inline-flex items-center px-3.5 py-1.5 rounded-xl font-bold whitespace-nowrap transition cursor-pointer"
                    :class="period === 'bulanan' ? 'bg-[#3B2A20] text-[#FAF6EF]' : 'bg-[#FAF6EF] text-[#6F6259] hover:bg-[#F2ECE1]'"
                >
                    Bulanan (30 Hari)
                </button>
                <span v-if="loading" class="text-xs font-bold text-[#A9552F] animate-pulse">Memuat...</span>
            </div>

            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                <a
                    :href="routes.salesReport + '?period=' + period"
                    class="min-h-[40px] flex-1 sm:flex-none inline-flex items-center justify-center px-3.5 py-2 rounded-xl bg-white border border-[#D6CBBC] font-bold text-[#3B2A20] hover:bg-[#F2ECE1] whitespace-nowrap"
                >
                    Laporan Penjualan →
                </a>
                <a
                    :href="routes.revenueReport + '?period=' + period"
                    class="min-h-[40px] flex-1 sm:flex-none inline-flex items-center justify-center px-3.5 py-2 rounded-xl bg-[#3B2A20] font-bold text-white hover:bg-[#2A1E17] whitespace-nowrap"
                >
                    Laporan Pendapatan →
                </a>
            </div>
        </div>

        <!-- Core Executive KPIs -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="rounded-2xl border p-4 sm:p-5 bg-[#3B2A20] text-[#FAF6EF] border-[#3B2A20] shadow-xs min-w-0">
                <span class="text-xs font-bold uppercase tracking-wider text-[#FAF6EF]/80">Total Pendapatan Bersih (Revenue)</span>
                <div class="mt-2 text-xl sm:text-2xl font-extrabold tabular-nums break-words">{{ formatRupiah(summary.total_revenue) }}</div>
                <div class="mt-1 text-xs text-[#FAF6EF]/75">Tunai & QRIS (Dibayar/Selesai)</div>
            </div>
            <div class="rounded-2xl border p-4 sm:p-5 bg-white text-[#1F1A17] border-[#E6DED2] shadow-xs min-w-0">
                <span class="text-xs font-bold uppercase tracking-wider text-[#6F6259]">Penjualan Kotor (Gross Sales)</span>
                <div class="mt-2 text-xl sm:text-2xl font-extrabold tabular-nums break-words">{{ formatRupiah(summary.gross_sales) }}</div>
                <div class="mt-1 text-xs text-[#6F6259]">Potongan Diskon: {{ formatRupiah(summary.total_discount) }}</div>
            </div>
            <div class="rounded-2xl border p-4 sm:p-5 bg-white text-[#1F1A17] border-[#E6DED2] shadow-xs min-w-0">
                <span class="text-xs font-bold uppercase tracking-wider text-[#6F6259]">Total Transaksi Dilayani</span>
                <div class="mt-2 text-xl sm:text-2xl font-extrabold tabular-nums">{{ summary.tx_count }}</div>
                <div class="mt-1 text-xs text-[#6F6259]">AOV: {{ formatRupiah(summary.aov) }} / transaksi</div>
            </div>
            <div class="rounded-2xl border p-4 sm:p-5 bg-white text-[#1F1A17] border-[#E6DED2] shadow-xs min-w-0">
                <span class="text-xs font-bold uppercase tracking-wider text-[#6F6259]">Repeat Orders Member</span>
                <div class="mt-2 text-xl sm:text-2xl font-extrabold tabular-nums">{{ summary.repeat_orders_count }} Order</div>
                <div class="mt-1 text-xs text-[#6F6259]">Member Baru: {{ summary.new_members_count }} orang</div>
            </div>
        </div>

        <!-- Revenue Streams -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="p-4 sm:p-5 rounded-2xl bg-white border border-[#E6DED2] shadow-sm min-w-0">
                <span class="text-xs uppercase font-bold text-[#6F6259]">Pendapatan Tunai di Kasir</span>
                <div class="text-xl font-black text-[#1F1A17] mt-1 tabular-nums break-words">{{ formatRupiah(summary.tunai_revenue) }}</div>
                <div class="text-xs text-[#6F6259] mt-1">{{ summary.tunai_count }} Transaksi Tunai Terverifikasi</div>
            </div>
            <div class="p-4 sm:p-5 rounded-2xl bg-white border border-[#E6DED2] shadow-sm min-w-0">
                <span class="text-xs uppercase font-bold text-[#6F6259]">Pendapatan QRIS Digital</span>
                <div class="text-xl font-black text-[#1F1A17] mt-1 tabular-nums break-words">{{ formatRupiah(summary.qris_revenue) }}</div>
                <div class="text-xs text-[#6F6259] mt-1">{{ summary.qris_count }} Transaksi QRIS Terverifikasi Gateway</div>
            </div>
            <div class="p-4 sm:p-5 rounded-2xl bg-white border border-[#E6DED2] shadow-sm min-w-0">
                <span class="text-xs uppercase font-bold text-[#6F6259]">Rata-rata Waktu Sajian Dapur</span>
                <div class="text-xl font-black text-[#1F1A17] mt-1 tabular-nums">{{ summary.avg_prep_minutes }} Menit</div>
                <div class="text-xs text-[#6F6259] mt-1">Kecepatan Pelayanan (Dibayar → Siap)</div>
            </div>
        </div>

        <!-- Interactive Executive Trend Chart -->
        <div class="bg-white rounded-2xl border border-[#E6DED2] p-4 sm:p-5 shadow-sm space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm sm:text-base font-extrabold text-[#1F1A17]">Visualisasi Tren Eksekutif ({{ periodLabel }})</h3>
                    <p class="text-xs text-[#6F6259]">Pilih metrik untuk membandingkan tren pendapatan, transaksi, atau metode pembayaran.</p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    <button
                        type="button"
                        @click="chartMetric = 'revenue'"
                        class="px-3 py-1.5 rounded-xl font-bold transition cursor-pointer"
                        :class="chartMetric === 'revenue' ? 'bg-[#3B2A20] text-[#FAF6EF]' : 'bg-[#FAF6EF] text-[#6F6259] hover:bg-[#F2ECE1]'"
                    >
                        Pendapatan
                    </button>
                    <button
                        type="button"
                        @click="chartMetric = 'transactions'"
                        class="px-3 py-1.5 rounded-xl font-bold transition cursor-pointer"
                        :class="chartMetric === 'transactions' ? 'bg-[#3B2A20] text-[#FAF6EF]' : 'bg-[#FAF6EF] text-[#6F6259] hover:bg-[#F2ECE1]'"
                    >
                        Transaksi
                    </button>
                    <button
                        type="button"
                        @click="chartMetric = 'payment'"
                        class="px-3 py-1.5 rounded-xl font-bold transition cursor-pointer"
                        :class="chartMetric === 'payment' ? 'bg-[#3B2A20] text-[#FAF6EF]' : 'bg-[#FAF6EF] text-[#6F6259] hover:bg-[#F2ECE1]'"
                    >
                        Tunai vs QRIS
                    </button>
                </div>
            </div>
            <div class="h-60 sm:h-72 w-full">
                <canvas ref="canvasRef"></canvas>
            </div>
        </div>

        <!-- Breakdown Table -->
        <div class="bg-white rounded-2xl border border-[#E6DED2] shadow-sm overflow-hidden">
            <div class="p-4 border-b border-[#E6DED2]">
                <h3 class="text-sm font-extrabold text-[#1F1A17]">Tren Penjualan & Pendapatan Berkala ({{ periodLabel }})</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[700px] text-left text-xs">
                    <thead class="bg-[#F2ECE1] border-b border-[#E6DED2] text-[#3B2A20] font-extrabold uppercase">
                        <tr>
                            <th class="px-4 py-3 whitespace-nowrap">Periode</th>
                            <th class="px-4 py-3 text-center whitespace-nowrap">Transaksi</th>
                            <th class="px-4 py-3 text-center whitespace-nowrap">Porsi Terjual</th>
                            <th class="px-4 py-3 text-right whitespace-nowrap">Penjualan Kotor</th>
                            <th class="px-4 py-3 text-right whitespace-nowrap">Diskon Promo</th>
                            <th class="px-4 py-3 text-right whitespace-nowrap">Pendapatan Bersih</th>
                            <th class="px-4 py-3 text-center whitespace-nowrap">Member vs Tamu</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F2ECE1]">
                        <tr v-if="breakdown.length === 0">
                            <td colspan="7" class="px-4 py-8 text-center text-[#6F6259]">Belum ada transaksi pada periode ini.</td>
                        </tr>
                        <tr v-for="(b, idx) in breakdown" :key="idx" class="hover:bg-[#FAF6EF]/60">
                            <td class="px-4 py-3.5 font-bold text-[#1F1A17] whitespace-nowrap">{{ b.period_label }}</td>
                            <td class="px-4 py-3.5 text-center font-bold tabular-nums whitespace-nowrap">{{ b.tx_count }}</td>
                            <td class="px-4 py-3.5 text-center tabular-nums whitespace-nowrap">{{ b.items_sold }}</td>
                            <td class="px-4 py-3.5 text-right tabular-nums whitespace-nowrap">{{ formatRupiah(b.gross_sales) }}</td>
                            <td class="px-4 py-3.5 text-right tabular-nums text-[#1F7A4C] whitespace-nowrap">-{{ formatRupiah(b.discount_amount) }}</td>
                            <td class="px-4 py-3.5 text-right font-extrabold text-[#3B2A20] tabular-nums whitespace-nowrap">{{ formatRupiah(b.total_revenue) }}</td>
                            <td class="px-4 py-3.5 text-center text-[#6F6259] whitespace-nowrap">{{ b.member_tx }} / {{ b.guest_tx }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
