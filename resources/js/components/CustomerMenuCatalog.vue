<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    categories: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    featuredProductIds: { type: Array, default: () => [] },
    featuredPromotions: { type: Array, default: () => [] },
    initialSearch: { type: String, default: '' },
    selectedCategory: { type: [String, Number], default: null },
    cartSummary: {
        type: Object,
        default: () => ({ item_count: 0, subtotal: 0 }),
    },
    routes: { type: Object, required: true },
    logoUrl: { type: String, required: true },
});

const searchQuery = ref(props.initialSearch || '');
const cart = ref({
    item_count: Number(props.cartSummary?.item_count || 0),
    subtotal: Number(props.cartSummary?.subtotal || 0),
});

const addingProductId = ref(null);
const toast = ref({ show: false, type: 'success', message: '' });
let toastTimer = null;

// Quick-view modal state
const selectedProduct = ref(null);
const modalQty = ref(1);
const modalNote = ref('');
const modalSubmitting = ref(false);

// Scrollspy refs & state
const navWrapperRef = ref(null);
const chipsContainerRef = ref(null);
const activeSlug = ref('menu-andalan');
const navElevated = ref(false);
let isProgrammaticScroll = false;
let scrollLockTimer = null;
let scrollTicking = false;
let cachedStickyOffset = 132;
let cachedSectionOffsets = [];
let resizeTimer = null;

const normalizedSearch = computed(() => searchQuery.value.trim().toLowerCase());

const filteredProducts = computed(() => {
    const q = normalizedSearch.value;
    if (!q) return props.products;
    return props.products.filter((p) => {
        const name = (p.name || '').toLowerCase();
        const desc = (p.description || '').toLowerCase();
        const cat = (p.category_name || '').toLowerCase();
        return name.includes(q) || desc.includes(q) || cat.includes(q);
    });
});

const featuredProducts = computed(() => {
    const idSet = new Set(props.featuredProductIds);
    return filteredProducts.value.filter((p) => idSet.has(p.id) && p.is_available);
});

const showFeaturedSection = computed(() => {
    return featuredProducts.value.length > 0 || (props.featuredPromotions.length > 0 && normalizedSearch.value === '');
});

const activeCategorySections = computed(() => {
    return props.categories
        .map((cat) => ({
            ...cat,
            items: filteredProducts.value.filter((p) => p.category_id === cat.id),
        }))
        .filter((cat) => cat.items.length > 0);
});

function formatRupiah(amount) {
    return 'Rp' + Number(amount || 0).toLocaleString('id-ID');
}

function showToast(message, type = 'success') {
    toast.value = { show: true, type, message };
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toast.value.show = false;
    }, 2800);
}

function syncHeaderCartBadge(count) {
    document.querySelectorAll('[data-cart-badge]').forEach((badge) => {
        badge.textContent = String(count);
        if (count > 0) {
            badge.classList.remove('hidden');
        } else {
            badge.classList.add('hidden');
        }
    });
}

async function addToCart(product, quantity = 1, note = '') {
    if (!product || !product.is_available) return false;
    addingProductId.value = product.id;

    try {
        const { data } = await window.axios.post(props.routes.addToCart, {
            product_id: product.id,
            quantity,
            note: note.trim() || null,
        });

        if (data?.cart_summary) {
            cart.value = {
                item_count: Number(data.cart_summary.item_count || 0),
                subtotal: Number(data.cart_summary.subtotal || 0),
            };
            syncHeaderCartBadge(cart.value.item_count);
        }

        showToast(data?.message || `${product.name} ditambahkan ke keranjang.`, 'success');
        return true;
    } catch (err) {
        const msg = err?.response?.data?.message || 'Gagal menambahkan ke keranjang. Coba lagi.';
        showToast(msg, 'error');
        return false;
    } finally {
        addingProductId.value = null;
    }
}

function openProductModal(product) {
    selectedProduct.value = product;
    modalQty.value = 1;
    modalNote.value = '';
}

function closeProductModal() {
    selectedProduct.value = null;
}

async function submitModalAddToCart() {
    if (!selectedProduct.value || modalSubmitting.value) return;
    modalSubmitting.value = true;
    const ok = await addToCart(selectedProduct.value, modalQty.value, modalNote.value);
    modalSubmitting.value = false;
    if (ok) {
        closeProductModal();
    }
}

function recalculateSectionOffsets() {
    const header = document.querySelector('header');
    const headerHeight = header ? header.offsetHeight : 64;
    const navHeight = navWrapperRef.value ? navWrapperRef.value.offsetHeight : 56;
    cachedStickyOffset = headerHeight + navHeight + 12;

    const sections = document.querySelectorAll('[data-category-section]');
    const scrollY = window.scrollY;
    cachedSectionOffsets = Array.from(sections).map((sec) => ({
        slug: sec.getAttribute('data-category-section'),
        top: sec.getBoundingClientRect().top + scrollY,
    }));
}

function getStickyOffset() {
    return cachedStickyOffset;
}

function centerActiveChip(slug) {
    const container = chipsContainerRef.value;
    if (!container) return;
    const chip = container.querySelector(`[data-category-chip="${slug}"]`);
    if (!chip) return;
    const targetLeft = chip.offsetLeft - container.clientWidth / 2 + chip.offsetWidth / 2;
    container.scrollTo({
        left: Math.max(0, targetLeft),
        behavior: 'smooth',
    });
}

function scrollToCategory(slug, smooth = true) {
    isProgrammaticScroll = true;
    if (scrollLockTimer) clearTimeout(scrollLockTimer);

    activeSlug.value = slug;
    centerActiveChip(slug);

    const targetSection = document.querySelector(`[data-category-section="${slug}"]`);
    if (targetSection) {
        const targetY = Math.max(0, targetSection.getBoundingClientRect().top + window.scrollY - getStickyOffset());
        window.scrollTo({
            top: targetY,
            behavior: smooth ? 'smooth' : 'auto',
        });
    }

    scrollLockTimer = setTimeout(() => {
        isProgrammaticScroll = false;
    }, smooth ? 750 : 100);
}

function updateScrollspy() {
    const scrollY = window.scrollY;
    const shouldElevate = scrollY > 20;
    if (navElevated.value !== shouldElevate) {
        navElevated.value = shouldElevate;
    }
    if (isProgrammaticScroll || cachedSectionOffsets.length === 0) return;

    const isAtBottom =
        scrollY > 80 &&
        window.innerHeight + scrollY >= document.documentElement.scrollHeight - 25;

    if (isAtBottom) {
        const lastSlug = cachedSectionOffsets[cachedSectionOffsets.length - 1].slug;
        if (lastSlug && activeSlug.value !== lastSlug) {
            activeSlug.value = lastSlug;
            centerActiveChip(lastSlug);
        }
        return;
    }

    const triggerY = scrollY + cachedStickyOffset + 40;
    let current = cachedSectionOffsets[0].slug;

    for (let i = 0; i < cachedSectionOffsets.length; i++) {
        if (cachedSectionOffsets[i].top <= triggerY) {
            current = cachedSectionOffsets[i].slug;
        } else {
            break;
        }
    }

    if (current && activeSlug.value !== current) {
        activeSlug.value = current;
        centerActiveChip(current);
    }
}

function handleResize() {
    if (resizeTimer) clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => {
        recalculateSectionOffsets();
        updateScrollspy();
    }, 150);
}

function handleScroll() {
    if (!scrollTicking) {
        window.requestAnimationFrame(() => {
            updateScrollspy();
            scrollTicking = false;
        });
        scrollTicking = true;
    }
}

function handleScrollEnd() {
    if (isProgrammaticScroll) {
        if (scrollLockTimer) clearTimeout(scrollLockTimer);
        isProgrammaticScroll = false;
    }
}

function handleKeydown(e) {
    if (e.key === 'Escape' && selectedProduct.value) {
        closeProductModal();
    }
}

watch(normalizedSearch, () => {
    nextTick(() => {
        recalculateSectionOffsets();
        updateScrollspy();
    });
});

onMounted(() => {
    recalculateSectionOffsets();
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('scrollend', handleScrollEnd, { passive: true });
    window.addEventListener('resize', handleResize, { passive: true });
    document.addEventListener('keydown', handleKeydown);

    if (props.selectedCategory) {
        const target = activeCategorySections.value.find(
            (c) => c.slug === String(props.selectedCategory) || String(c.id) === String(props.selectedCategory)
        );
        if (target) {
            setTimeout(() => scrollToCategory(target.slug, true), 100);
            return;
        }
    }

    if (window.location.hash && window.location.hash.startsWith('#category-')) {
        const hashSlug = window.location.hash.replace('#category-', '');
        setTimeout(() => scrollToCategory(hashSlug, true), 100);
        return;
    }

    if (!showFeaturedSection.value && activeCategorySections.value.length > 0) {
        activeSlug.value = activeCategorySections.value[0].slug;
    }
    updateScrollspy();
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('scrollend', handleScrollEnd);
    window.removeEventListener('resize', handleResize);
    document.removeEventListener('keydown', handleKeydown);
    if (toastTimer) clearTimeout(toastTimer);
    if (scrollLockTimer) clearTimeout(scrollLockTimer);
    if (resizeTimer) clearTimeout(resizeTimer);
});
</script>

<template>
    <div class="space-y-4">
        <!-- Live Toast Notification -->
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
                class="fixed top-20 right-4 left-4 sm:left-auto sm:max-w-sm z-50 px-4 py-3 rounded-2xl shadow-lg border text-xs sm:text-sm font-bold flex items-center justify-between gap-3"
                :class="
                    toast.type === 'error'
                        ? 'bg-[#FEE2E2] border-[#FCA5A5] text-[#991B1B]'
                        : 'bg-[#3B2A20] border-[#A9552F]/40 text-[#FAF6EF]'
                "
            >
                <span class="truncate">{{ toast.message }}</span>
                <a
                    v-if="toast.type !== 'error'"
                    :href="routes.cart"
                    class="px-2.5 py-1 rounded-lg bg-[#A9552F] text-white text-[11px] font-extrabold whitespace-nowrap shrink-0 hover:bg-[#8E4423] transition"
                >
                    Lihat →
                </a>
            </div>
        </transition>

        <!-- Instant Live Search Bar -->
        <div class="flex gap-2">
            <div class="relative flex-1 min-w-0">
                <svg
                    class="w-4 h-4 text-[#6F6259] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    stroke-width="2"
                >
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                </svg>
                <input
                    v-model="searchQuery"
                    type="search"
                    placeholder="Cari kopi, minuman, makanan..."
                    aria-label="Cari menu"
                    class="w-full min-h-[44px] pl-10 pr-4 py-2 rounded-xl bg-white border border-[#D6CBBC] text-sm focus:outline-none focus:ring-2 focus:ring-[#A9552F]"
                />
            </div>
            <button
                v-if="searchQuery.trim() !== ''"
                type="button"
                @click="searchQuery = ''"
                class="min-h-[44px] px-4 rounded-xl border border-[#D6CBBC] bg-white text-[#6F6259] text-xs font-bold hover:bg-[#F2ECE1] transition shrink-0 cursor-pointer"
            >
                Reset
            </button>
        </div>

        <!-- Sticky Category Pill Chips (Scrollspy Navigation) -->
        <div
            v-if="filteredProducts.length > 0"
            ref="navWrapperRef"
            class="sticky top-16 z-20 -mx-3.5 sm:-mx-6 lg:-mx-8 px-3.5 sm:px-6 lg:px-8 py-2.5 bg-[#FAF6EF] border-b border-[#E6DED2]/80 transition-shadow"
            :class="{ 'shadow-xs': navElevated }"
        >
            <div ref="chipsContainerRef" class="relative flex items-center gap-2 overflow-x-auto pb-0.5 scroll-smooth no-scrollbar">
                <a
                    v-if="showFeaturedSection"
                    href="#category-menu-andalan"
                    data-category-chip="menu-andalan"
                    :aria-current="activeSlug === 'menu-andalan' ? 'true' : 'false'"
                    @click.prevent="scrollToCategory('menu-andalan', true)"
                    class="category-chip min-h-[40px] px-4 py-1.5 rounded-full border text-xs font-bold whitespace-nowrap transition inline-flex items-center gap-1.5 shrink-0 cursor-pointer"
                    :class="
                        activeSlug === 'menu-andalan'
                            ? 'bg-[#3B2A20] text-[#FAF6EF] border-[#3B2A20] shadow-xs'
                            : 'bg-white border-[#D6CBBC] text-[#6F6259] hover:border-[#3B2A20]/50 hover:text-[#1F1A17]'
                    "
                >
                    <svg class="w-3.5 h-3.5 text-[#A9552F] shrink-0" fill="currentColor" viewBox="0 0 20 20">
                        <path
                            d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"
                        />
                    </svg>
                    <span>Menu Andalan & Promo</span>
                </a>

                <a
                    v-for="cat in activeCategorySections"
                    :key="cat.id"
                    :href="'#category-' + cat.slug"
                    :data-category-chip="cat.slug"
                    :data-category-id="cat.id"
                    :aria-current="activeSlug === cat.slug ? 'true' : 'false'"
                    @click.prevent="scrollToCategory(cat.slug, true)"
                    class="category-chip min-h-[40px] px-4 py-1.5 rounded-full border text-xs font-bold whitespace-nowrap transition inline-flex items-center gap-1.5 shrink-0 cursor-pointer"
                    :class="
                        activeSlug === cat.slug
                            ? 'bg-[#3B2A20] text-[#FAF6EF] border-[#3B2A20] shadow-xs'
                            : 'bg-white border-[#D6CBBC] text-[#6F6259] hover:border-[#3B2A20]/50 hover:text-[#1F1A17]'
                    "
                >
                    <span>{{ cat.name }}</span>
                </a>
            </div>
        </div>

        <!-- Empty State when search matches nothing -->
        <div
            v-if="filteredProducts.length === 0"
            class="rounded-2xl border border-dashed border-[#D6CBBC] bg-[#FAF6EF] p-6 sm:p-8 text-center"
        >
            <img :src="logoUrl" alt="774 HUB" class="mx-auto w-12 h-12 rounded-full object-cover shadow-xs" />
            <h3 class="mt-3 text-base font-bold text-[#1F1A17]">Menu Tidak Ditemukan</h3>
            <p class="mt-1 text-sm text-[#6F6259] max-w-md mx-auto">
                Tidak ada produk yang cocok dengan pencarian "{{ searchQuery }}".
            </p>
            <div class="mt-4">
                <button
                    type="button"
                    @click="searchQuery = ''"
                    class="inline-flex items-center justify-center min-h-[44px] px-5 py-2.5 rounded-xl bg-[#3B2A20] text-[#FAF6EF] text-sm font-semibold hover:bg-[#2A1E17] transition cursor-pointer"
                >
                    Reset Pencarian
                </button>
            </div>
        </div>

        <!-- Product Sections -->
        <div v-else id="menu-catalog-top" class="space-y-8 pt-1">
            <!-- Section: Menu Andalan & Promo -->
            <section
                v-if="showFeaturedSection"
                id="category-menu-andalan"
                data-category-section="menu-andalan"
                class="scroll-mt-32"
            >
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3.5 pb-2 border-b border-[#E6DED2]">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-1.5 h-4 rounded-full bg-[#A9552F] shrink-0"></span>
                        <h2 class="text-sm sm:text-base font-extrabold text-[#1F1A17] tracking-tight">
                            Menu Andalan & Promo
                        </h2>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full bg-[#FEF3C7] border border-[#FCD34D] text-[11px] font-extrabold text-[#92400E] whitespace-nowrap shrink-0">
                        ★ Favorit Pelanggan
                    </span>
                </div>

                <!-- Active Promotions Banner -->
                <div
                    v-if="featuredPromotions.length > 0 && normalizedSearch === ''"
                    class="mb-4 rounded-2xl bg-gradient-to-r from-[#3B2A20] to-[#523A2C] text-[#FAF6EF] p-3.5 sm:p-4 shadow-sm"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-full bg-[#A9552F] text-white text-[10px] font-extrabold uppercase tracking-wider">
                                Promo Aktif
                            </span>
                            <span class="text-xs font-bold text-[#FAF6EF]/90">Penawaran Spesial Hari Ini</span>
                        </div>
                        <a :href="routes.promotions" class="text-[11px] font-bold text-[#FCD34D] hover:underline whitespace-nowrap shrink-0">
                            Lihat Semua →
                        </a>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-2.5">
                        <a
                            v-for="promo in featuredPromotions"
                            :key="promo.id"
                            :href="routes.promotions"
                            class="rounded-xl bg-white/10 hover:bg-white/15 border border-white/15 p-3 transition flex flex-col justify-between"
                        >
                            <div>
                                <div class="text-[11px] font-extrabold text-[#FCD34D]">{{ promo.benefit_label }}</div>
                                <div class="text-xs font-bold text-white line-clamp-1 mt-0.5">{{ promo.name }}</div>
                            </div>
                            <div v-if="promo.min_transaction > 0" class="mt-1.5 text-[10px] text-[#FAF6EF]/75">
                                Min. transaksi {{ formatRupiah(promo.min_transaction) }}
                            </div>
                        </a>
                    </div>
                </div>

                <!-- Featured Products Grid -->
                <div
                    v-if="featuredProducts.length > 0"
                    class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3 sm:gap-4 lg:gap-5"
                >
                    <div v-for="product in featuredProducts" :key="'feat-' + product.id" class="group flex flex-col">
                        <div class="relative aspect-square w-full rounded-2xl bg-[#F2ECE1] border border-[#E6DED2] overflow-hidden shadow-xs">
                            <button
                                type="button"
                                @click="openProductModal(product)"
                                class="block w-full h-full text-left cursor-pointer focus:outline-none"
                            >
                                <img
                                    v-if="product.image_url"
                                    :src="product.image_url"
                                    :alt="product.name"
                                    loading="lazy"
                                    decoding="async"
                                    class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                                />
                                <div
                                    v-else
                                    class="w-full h-full flex items-center justify-center p-4 bg-gradient-to-br from-[#F7F1E8] to-[#EFE6D8]"
                                >
                                    <img :src="logoUrl" alt="" aria-hidden="true" class="w-11 h-11 rounded-full object-cover opacity-20" />
                                </div>
                            </button>

                            <span class="pointer-events-none absolute top-0 left-0 px-2.5 py-1 rounded-br-xl bg-[#FEF3C7]/95 text-[#92400E] text-[10px] font-extrabold tracking-tight shadow-xs">
                                ★ Andalan
                            </span>

                            <button
                                v-if="product.is_available"
                                type="button"
                                :disabled="addingProductId === product.id"
                                :aria-label="'Tambah ' + product.name + ' ke keranjang'"
                                @click.stop="addToCart(product, 1)"
                                class="absolute bottom-2.5 right-2.5 z-10 w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-white text-[#3B2A20] border-2 border-[#3B2A20] shadow-md hover:bg-[#3B2A20] hover:text-[#FAF6EF] active:scale-95 transition flex items-center justify-center cursor-pointer disabled:opacity-60"
                            >
                                <svg
                                    v-if="addingProductId === product.id"
                                    class="w-4 h-4 animate-spin"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                >
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                </svg>
                                <svg v-else class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.75">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
                                </svg>
                            </button>
                        </div>

                        <button
                            type="button"
                            @click="openProductModal(product)"
                            class="mt-2 block flex-1 text-left cursor-pointer focus:outline-none"
                        >
                            <div class="text-sm sm:text-base font-extrabold text-[#1F1A17] tabular-nums leading-tight">
                                {{ product.formatted_price }}
                            </div>
                            <h3 class="mt-1 text-xs sm:text-sm font-semibold text-[#1F1A17] leading-snug line-clamp-2 group-hover:text-[#A9552F] transition">
                                {{ product.name }}
                            </h3>
                            <div class="mt-1.5 flex flex-wrap items-center gap-1">
                                <span class="px-2 py-0.5 rounded-md bg-[#F2ECE1] text-[10px] font-semibold text-[#6F6259] truncate max-w-full">
                                    {{ product.category_name }}
                                </span>
                            </div>
                        </button>
                    </div>
                </div>
            </section>

            <!-- Category Sections -->
            <section
                v-for="cat in activeCategorySections"
                :key="cat.id"
                :id="'category-' + cat.slug"
                :data-category-section="cat.slug"
                :data-category-id="cat.id"
                class="scroll-mt-32 menu-category-section"
            >
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3.5 pb-2 border-b border-[#E6DED2]">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-1.5 h-4 rounded-full bg-[#A9552F] shrink-0"></span>
                        <h2 class="text-sm sm:text-base font-extrabold text-[#1F1A17] tracking-tight">
                            {{ cat.name }}
                        </h2>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full bg-[#F2ECE1] border border-[#E6DED2] text-[11px] font-bold text-[#6F6259] whitespace-nowrap shrink-0">
                        {{ cat.items.length }} menu
                    </span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3 sm:gap-4 lg:gap-5">
                    <div
                        v-for="product in cat.items"
                        :key="product.id"
                        class="group flex flex-col"
                        :class="{ 'opacity-60': !product.is_available }"
                    >
                        <div class="relative aspect-square w-full rounded-2xl bg-[#F2ECE1] border border-[#E6DED2] overflow-hidden shadow-xs">
                            <button
                                type="button"
                                @click="openProductModal(product)"
                                class="block w-full h-full text-left cursor-pointer focus:outline-none"
                            >
                                <img
                                    v-if="product.image_url"
                                    :src="product.image_url"
                                    :alt="product.name"
                                    loading="lazy"
                                    decoding="async"
                                    class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                                />
                                <div
                                    v-else
                                    class="w-full h-full flex items-center justify-center p-4 bg-gradient-to-br from-[#F7F1E8] to-[#EFE6D8]"
                                >
                                    <img :src="logoUrl" alt="" aria-hidden="true" class="w-11 h-11 rounded-full object-cover opacity-20" />
                                </div>
                            </button>

                            <span
                                v-if="!product.is_available"
                                class="pointer-events-none absolute top-0 left-0 px-2.5 py-1 rounded-br-xl bg-[#FEE2E2]/95 text-[#991B1B] text-[10px] font-extrabold shadow-xs"
                            >
                                Habis
                            </span>
                            <span
                                v-else-if="product.is_featured"
                                class="pointer-events-none absolute top-0 left-0 px-2.5 py-1 rounded-br-xl bg-[#FEF3C7]/95 text-[#92400E] text-[10px] font-extrabold shadow-xs"
                            >
                                ★ Andalan
                            </span>

                            <button
                                v-if="product.is_available"
                                type="button"
                                :disabled="addingProductId === product.id"
                                :aria-label="'Tambah ' + product.name + ' ke keranjang'"
                                @click.stop="addToCart(product, 1)"
                                class="absolute bottom-2.5 right-2.5 z-10 w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-white text-[#3B2A20] border-2 border-[#3B2A20] shadow-md hover:bg-[#3B2A20] hover:text-[#FAF6EF] active:scale-95 transition flex items-center justify-center cursor-pointer disabled:opacity-60"
                            >
                                <svg
                                    v-if="addingProductId === product.id"
                                    class="w-4 h-4 animate-spin"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                >
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                </svg>
                                <svg v-else class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.75">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
                                </svg>
                            </button>
                            <button
                                v-else
                                type="button"
                                disabled
                                aria-label="Stok habis"
                                class="absolute bottom-2.5 right-2.5 z-10 w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-gray-200/95 text-gray-400 border border-gray-300 flex items-center justify-center cursor-not-allowed"
                            >
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <button
                            type="button"
                            @click="openProductModal(product)"
                            class="mt-2 block flex-1 text-left cursor-pointer focus:outline-none"
                        >
                            <div class="text-sm sm:text-base font-extrabold text-[#1F1A17] tabular-nums leading-tight">
                                {{ product.formatted_price }}
                            </div>
                            <h3 class="mt-1 text-xs sm:text-sm font-semibold text-[#1F1A17] leading-snug line-clamp-2 group-hover:text-[#A9552F] transition">
                                {{ product.name }}
                            </h3>
                        </button>
                    </div>
                </div>
            </section>
        </div>

        <!-- Floating Checkout Bar -->
        <div v-if="cart.item_count > 0" class="sticky bottom-18 md:bottom-5 z-20 mt-4 max-w-2xl mx-auto">
            <a
                :href="routes.cart"
                class="flex flex-wrap sm:flex-nowrap items-center justify-between gap-2.5 px-4 sm:px-5 py-3.5 rounded-2xl bg-[#3B2A20] text-[#FAF6EF] shadow-lg hover:bg-[#2A1E17] transition"
            >
                <div class="min-w-0">
                    <div class="text-xs font-semibold text-[#FAF6EF]/80">{{ cart.item_count }} Item di Keranjang</div>
                    <div class="text-base font-extrabold tabular-nums">{{ formatRupiah(cart.subtotal) }}</div>
                </div>
                <span class="px-3.5 sm:px-4 py-2 rounded-xl bg-[#A9552F] text-white text-xs font-extrabold whitespace-nowrap shrink-0">
                    Keranjang & Checkout →
                </span>
            </a>
        </div>

        <!-- Quick-View Product Detail & Catatan Modal -->
        <transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition ease-in duration-150"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="selectedProduct"
                class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/60 backdrop-blur-xs"
                role="dialog"
                aria-modal="true"
                @click.self="closeProductModal"
            >
                <div class="w-full sm:max-w-md bg-white rounded-t-3xl sm:rounded-2xl border border-[#E6DED2] shadow-2xl overflow-hidden max-h-[90vh] flex flex-col">
                    <div class="relative overflow-y-auto p-5 space-y-4">
                        <button
                            type="button"
                            @click="closeProductModal"
                            aria-label="Tutup detail menu"
                            class="absolute top-3.5 right-3.5 z-10 w-9 h-9 rounded-full bg-white/90 hover:bg-[#F2ECE1] text-[#3B2A20] border border-[#E6DED2] flex items-center justify-center shadow-xs cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>

                        <div v-if="selectedProduct.image_url" class="overflow-hidden rounded-2xl border border-[#E6DED2] bg-[#FAF6EF]">
                            <img
                                :src="selectedProduct.image_url"
                                :alt="selectedProduct.name"
                                class="w-full max-h-60 object-cover"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#A9552F]">
                                    {{ selectedProduct.category_name }}
                                </span>
                                <span
                                    v-if="selectedProduct.is_featured"
                                    class="px-2 py-0.5 rounded-full bg-[#FEF3C7] text-[#92400E] text-[10px] font-extrabold"
                                >
                                    ★ Andalan
                                </span>
                            </div>

                            <div class="flex items-start justify-between gap-3">
                                <h3 class="text-lg sm:text-xl font-extrabold text-[#1F1A17] leading-snug">
                                    {{ selectedProduct.name }}
                                </h3>
                                <span class="text-base sm:text-lg font-extrabold text-[#3B2A20] tabular-nums whitespace-nowrap shrink-0">
                                    {{ selectedProduct.formatted_price }}
                                </span>
                            </div>

                            <p v-if="selectedProduct.description" class="text-xs sm:text-sm text-[#6F6259] leading-relaxed pt-1">
                                {{ selectedProduct.description }}
                            </p>
                        </div>

                        <div v-if="selectedProduct.is_available" class="pt-3 border-t border-[#E6DED2] space-y-3.5">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-xs font-bold uppercase tracking-wider text-[#3B2A20]">Jumlah</span>
                                <div class="inline-flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="modalQty = Math.max(1, modalQty - 1)"
                                        class="w-9 h-9 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-[#3B2A20] font-extrabold text-base hover:bg-[#F2ECE1] cursor-pointer"
                                    >
                                        −
                                    </button>
                                    <span class="w-8 text-center text-sm font-extrabold tabular-nums">{{ modalQty }}</span>
                                    <button
                                        type="button"
                                        @click="modalQty = Math.min(99, modalQty + 1)"
                                        class="w-9 h-9 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-[#3B2A20] font-extrabold text-base hover:bg-[#F2ECE1] cursor-pointer"
                                    >
                                        +
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#3B2A20] mb-1">
                                    Catatan Khusus (Opsional)
                                </label>
                                <input
                                    v-model="modalNote"
                                    type="text"
                                    maxlength="200"
                                    placeholder="Contoh: Less sugar, es sedikit"
                                    class="w-full min-h-[42px] px-3.5 py-2 rounded-xl border border-[#D6CBBC] bg-[#FAF6EF] text-sm focus:outline-none focus:ring-2 focus:ring-[#A9552F]"
                                />
                            </div>

                            <button
                                type="button"
                                :disabled="modalSubmitting"
                                @click="submitModalAddToCart"
                                class="w-full min-h-[46px] px-4 py-2.5 rounded-xl bg-[#3B2A20] text-[#FAF6EF] text-sm font-extrabold hover:bg-[#2A1E17] transition cursor-pointer disabled:opacity-60"
                            >
                                {{
                                    modalSubmitting
                                        ? 'Menambahkan...'
                                        : '+ Tambah ke Keranjang • ' + formatRupiah(selectedProduct.price * modalQty)
                                }}
                            </button>
                        </div>

                        <div
                            v-else
                            class="p-3.5 rounded-xl bg-[#FEE2E2] text-[#991B1B] text-xs font-bold text-center"
                        >
                            Maaf, menu ini sedang habis dan tidak dapat dipesan saat ini.
                        </div>
                    </div>
                </div>
            </div>
        </transition>
    </div>
</template>
