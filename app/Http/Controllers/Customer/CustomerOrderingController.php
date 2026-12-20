<?php

namespace App\Http\Controllers\Customer;

use App\Domain\Invoice\InvoiceService;
use App\Domain\Ordering\OrderPricingService;
use App\Domain\Ordering\OrderService;
use App\Domain\Payment\PaymentService;
use App\Domain\Promotion\PromotionEngine;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PromotionRuleType;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Models\Reward;
use App\Models\Setting;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerOrderingController extends Controller
{
    public function __construct(
        protected OrderPricingService $pricingService,
        protected OrderService $orderService,
        protected PaymentService $paymentService,
        protected PromotionEngine $promotionEngine,
        protected InvoiceService $invoiceService
    ) {}

    public function home(Request $request): RedirectResponse
    {
        if (! $request->session()->has('qr_table_id')) {
            $firstTable = DiningTable::query()->where('is_active', true)->orderBy('number')->first();
            if ($firstTable) {
                return redirect()->route('table.scan', ['qr_token' => $firstTable->qr_token]);
            }
        }

        return redirect()->route('menu.index');
    }

    /**
     * A1 QR Landing: /t/{qr_token} (FR-01, BPMN Step 1–2)
     * Directly binds table to session and redirects to menu catalog.
     */
    public function scanTable(Request $request, string $qr_token): View|RedirectResponse
    {
        $table = DiningTable::query()
            ->where('qr_token', $qr_token)
            ->where('is_active', true)
            ->first();

        if (! $table) {
            return view('customer.invalid-qr');
        }

        $request->session()->put('qr_table_id', $table->id);
        $request->session()->put('qr_table_number', $table->number);
        $request->session()->put('qr_table_label', $table->label);
        $request->session()->put('qr_token', $table->qr_token);

        if (! $request->session()->has('ordering_mode')) {
            $request->session()->put('ordering_mode', (auth()->check() && auth()->user()->hasRole('member')) ? 'member' : 'guest');
        }

        $redirect = redirect()->route('menu.index')
            ->with('toast_success', "QR Meja Terverifikasi • {$table->label}. Silakan pilih menu pesanan Anda.");

        if (! auth()->check()) {
            $redirect->with('prompt_member_modal', true);
        }

        return $redirect;
    }

    public function continueAsGuest(Request $request, string $qr_token): RedirectResponse
    {
        $table = DiningTable::query()
            ->where('qr_token', $qr_token)
            ->where('is_active', true)
            ->first();

        if (! $table) {
            return redirect()->route('table.scan', ['qr_token' => $qr_token]);
        }

        $request->session()->put('qr_table_id', $table->id);
        $request->session()->put('qr_table_number', $table->number);
        $request->session()->put('qr_table_label', $table->label);
        $request->session()->put('qr_token', $table->qr_token);
        $request->session()->put('ordering_mode', 'guest');

        return redirect()->route('menu.index');
    }

    /**
     * A2 Menu Homepage & A3 Category Filter: /menu
     */
    public function menu(Request $request): View
    {
        $table = $this->resolveSessionTable($request);

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $selectedCategory = $request->query('category');
        $search = trim((string) $request->query('q', ''));

        $productsQuery = Product::query()
            ->with('category')
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true));

        if ($search !== '') {
            $productsQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $products = $productsQuery
            ->withSum(['orderItems as total_sold_qty' => fn ($q) => $q->whereHas('order', fn ($oq) => $oq->paidRevenue())], 'quantity')
            ->orderByDesc('is_available')
            ->orderBy('id')
            ->get();

        $availableProducts = $products->where('is_available', true)->values();
        $curatedFeatured = $availableProducts->where('is_featured', true)->values();

        if ($curatedFeatured->isNotEmpty()) {
            $featuredProducts = $curatedFeatured;
        } else {
            $soldProducts = $availableProducts
                ->filter(fn (Product $p) => (int) ($p->total_sold_qty ?? 0) > 0)
                ->sortByDesc(fn (Product $p) => (int) ($p->total_sold_qty ?? 0))
                ->values();

            if ($soldProducts->count() >= 6) {
                $featuredProducts = $soldProducts->take(6)->values();
            } else {
                $pickedIds = $soldProducts->pluck('id')->all();
                $categoryReps = $availableProducts
                    ->reject(fn (Product $p) => in_array($p->id, $pickedIds, true))
                    ->groupBy('category_id')
                    ->map(fn ($group) => $group->first())
                    ->values();

                $featuredProducts = $soldProducts
                    ->concat($categoryReps)
                    ->concat($availableProducts)
                    ->unique('id')
                    ->take(6)
                    ->values();
            }
        }

        $now = now();
        $featuredPromotions = Promotion::query()
            ->where('is_active', true)
            ->where('rule_type', '!=', PromotionRuleType::ReturnTracking->value)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderBy('id')
            ->take(3)
            ->get();

        $cartSummary = $this->getCartSummary($request);
        $showMemberModal = (! auth()->check()) && (session('prompt_member_modal', false) || $request->boolean('auth_prompt'));

        $vueMenuProps = [
            'categories' => $categories->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
            ])->values()->all(),
            'products' => $products->map(fn (Product $p) => [
                'id' => $p->id,
                'category_id' => $p->category_id,
                'category_name' => $p->category?->name ?? '',
                'name' => $p->name,
                'slug' => $p->slug,
                'description' => $p->description,
                'price' => (int) $p->price,
                'formatted_price' => $p->formattedPrice(),
                'image_url' => $p->imageUrl(),
                'is_available' => (bool) $p->is_available,
                'is_featured' => (bool) $p->is_featured,
                'detail_url' => route('menu.show', ['product' => $p->slug]),
            ])->values()->all(),
            'featuredProductIds' => $featuredProducts->pluck('id')->values()->all(),
            'featuredPromotions' => $featuredPromotions->map(fn (Promotion $promo) => [
                'id' => $promo->id,
                'name' => $promo->name,
                'benefit_label' => $promo->benefitLabel(),
                'min_transaction' => (int) $promo->min_transaction,
            ])->values()->all(),
            'initialSearch' => $search,
            'selectedCategory' => $selectedCategory,
            'cartSummary' => [
                'item_count' => (int) $cartSummary['item_count'],
                'subtotal' => (int) $cartSummary['subtotal'],
            ],
            'routes' => [
                'addToCart' => route('cart.items.store'),
                'cart' => route('cart.index'),
                'promotions' => route('promotions.public'),
            ],
            'logoUrl' => asset('images/logo-774.png'),
        ];

        return view('customer.menu', [
            'table' => $table,
            'categories' => $categories,
            'products' => $products,
            'featuredProducts' => $featuredProducts,
            'featuredPromotions' => $featuredPromotions,
            'selectedCategory' => $selectedCategory,
            'search' => $search,
            'cartSummary' => $cartSummary,
            'showMemberModal' => $showMemberModal,
            'vueMenuProps' => $vueMenuProps,
        ]);
    }

    /**
     * A4 Product Detail: /menu/{product:slug}
     */
    public function productDetail(Request $request, Product $product): View
    {
        $product->load('category');
        abort_unless($product->is_active && ($product->category?->is_active ?? false), 404);
        $table = $this->resolveSessionTable($request);
        $cartSummary = $this->getCartSummary($request);

        return view('customer.product-detail', [
            'table' => $table,
            'product' => $product,
            'cartSummary' => $cartSummary,
        ]);
    }

    /**
     * A5 Cart Page: /cart
     */
    public function cart(Request $request): View
    {
        $table = $this->resolveSessionTable($request);
        $cartData = $this->getCartSummary($request);

        return view('customer.cart', [
            'table' => $table,
            'cartData' => $cartData,
            'vueCartProps' => [
                'initialCart' => $this->serializeCartForVue($cartData),
                'hasTable' => (bool) $table,
                'tableLabel' => $table?->label,
                'logoUrl' => asset('images/logo-774.png'),
                'routes' => [
                    'menu' => route('menu.index'),
                    'checkout' => route('checkout.index'),
                    'updateBase' => url('/cart/items'),
                ],
            ],
        ]);
    }

    public function addToCart(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'quantity.min' => 'Jumlah minimal 1.',
            'quantity.max' => 'Jumlah maksimal 99.',
            'note.max' => 'Catatan maksimal 200 karakter.',
        ]);

        $product = Product::query()->with('category')->findOrFail($validated['product_id']);
        if (! $product->is_active || ! $product->is_available || ! ($product->category?->is_active ?? false)) {
            $errorMsg = "Maaf, {$product->name} sedang habis atau tidak tersedia.";
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $errorMsg], 422);
            }

            return back()->with('toast_error', $errorMsg);
        }

        $cart = (array) $request->session()->get('customer_cart', []);
        $note = isset($validated['note']) ? trim(strip_tags((string) $validated['note'])) : '';
        $normalizedNote = strtolower($note);
        $matchedKey = null;

        foreach ($cart as $existingKey => $existingLine) {
            if (
                (int) ($existingLine['product_id'] ?? 0) === $product->id
                && strtolower(trim((string) ($existingLine['note'] ?? ''))) === $normalizedNote
            ) {
                $matchedKey = (string) $existingKey;
                break;
            }
        }

        if ($matchedKey !== null) {
            $cart[$matchedKey]['quantity'] = min(99, (int) $cart[$matchedKey]['quantity'] + (int) $validated['quantity']);
        } else {
            $lineKey = $product->id.'_'.md5($normalizedNote);
            $cart[$lineKey] = [
                'line_key' => $lineKey,
                'product_id' => $product->id,
                'quantity' => (int) $validated['quantity'],
                'note' => $note ?: null,
            ];
        }

        $request->session()->put('customer_cart', $cart);
        $successMsg = "{$product->name} ditambahkan ke keranjang.";

        if ($request->expectsJson()) {
            $summary = $this->getCartSummary($request);

            return response()->json([
                'ok' => true,
                'message' => $successMsg,
                'cart_summary' => [
                    'item_count' => (int) $summary['item_count'],
                    'subtotal' => (int) $summary['subtotal'],
                ],
            ]);
        }

        return back()->with('toast_success', $successMsg);
    }

    public function updateCartItem(Request $request, string $lineKey): RedirectResponse|JsonResponse
    {
        $cart = (array) $request->session()->get('customer_cart', []);
        if (! isset($cart[$lineKey])) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => 'Keranjang diperbarui.',
                    'cart_data' => $this->serializeCartForVue($this->getCartSummary($request)),
                ]);
            }

            return redirect()->route('cart.index');
        }

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:99'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $qty = (int) $validated['quantity'];
        if ($qty <= 0) {
            unset($cart[$lineKey]);
            $request->session()->put('customer_cart', $cart);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => 'Item dihapus dari keranjang.',
                    'cart_data' => $this->serializeCartForVue($this->getCartSummary($request)),
                ]);
            }

            return redirect()->route('cart.index')->with('toast_info', 'Item dihapus dari keranjang.');
        }

        $cart[$lineKey]['quantity'] = $qty;
        if ($request->has('note')) {
            $newNote = trim(strip_tags((string) $validated['note']));
            $normalizedNote = strtolower($newNote);
            $productId = (int) $cart[$lineKey]['product_id'];
            $cart[$lineKey]['note'] = $newNote ?: null;

            // Merge any other cart line that now shares the same product and note while keeping $lineKey stable
            foreach ($cart as $otherKey => $otherLine) {
                if (
                    (string) $otherKey !== $lineKey
                    && (int) ($otherLine['product_id'] ?? 0) === $productId
                    && strtolower(trim((string) ($otherLine['note'] ?? ''))) === $normalizedNote
                ) {
                    $cart[$lineKey]['quantity'] = min(99, (int) $cart[$lineKey]['quantity'] + (int) ($otherLine['quantity'] ?? 0));
                    unset($cart[$otherKey]);
                }
            }
        }

        $request->session()->put('customer_cart', $cart);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Keranjang diperbarui.',
                'cart_data' => $this->serializeCartForVue($this->getCartSummary($request)),
            ]);
        }

        return redirect()->route('cart.index')->with('toast_success', 'Keranjang diperbarui.');
    }

    public function removeCartItem(Request $request, string $lineKey): RedirectResponse|JsonResponse
    {
        $cart = (array) $request->session()->get('customer_cart', []);
        unset($cart[$lineKey]);
        $request->session()->put('customer_cart', $cart);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Item dihapus dari keranjang.',
                'cart_data' => $this->serializeCartForVue($this->getCartSummary($request)),
            ]);
        }

        return redirect()->route('cart.index')->with('toast_info', 'Item dihapus dari keranjang.');
    }

    /**
     * A6 Checkout Page: /checkout (Step 4 of 5)
     */
    public function checkout(Request $request): View|RedirectResponse|JsonResponse
    {
        $table = $this->resolveSessionTable($request);
        if (! $table) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Silakan pindai QR meja terlebih dahulu.'], 422);
            }

            return redirect()->route('menu.index')->with('toast_error', 'Silakan pindai QR meja terlebih dahulu untuk melanjutkan checkout.');
        }

        $cartData = $this->getCartSummary($request);
        if (empty($cartData['lines'])) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Keranjang pesanan masih kosong.'], 422);
            }

            return redirect()->route('menu.index')->with('toast_error', 'Keranjang pesanan masih kosong.');
        }

        if ($cartData['has_unavailable']) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Terdapat menu yang baru saja habis di keranjang Anda.'], 422);
            }

            return redirect()->route('cart.index')->with('toast_error', 'Terdapat menu yang baru saja habis di keranjang Anda. Silakan hapus item tersebut terlebih dahulu.');
        }

        $member = Auth::user()?->member;
        $eligiblePromos = $member ? $this->promotionEngine->eligiblePromotions($member, $cartData['subtotal'], now()) : collect();
        $activeVouchers = $member
            ? $member->rewardRedemptions()->with('reward')->where('status', 'active')->get()->filter->isUsable()
            : collect();
        $redeemableRewardsCount = $member
            ? Reward::query()->where('is_active', true)->where('points_cost', '<=', $member->points_balance)->count()
            : 0;

        $selectedPromoId = $request->query('promotion_id') ? (int) $request->query('promotion_id') : null;
        $selectedVoucherId = $request->query('reward_redemption_id') ? (int) $request->query('reward_redemption_id') : null;

        // Compute live preview with chosen promo/voucher
        try {
            $pricing = $this->pricingService->calculate(
                array_values($cartData['raw_lines']),
                $member,
                $selectedPromoId,
                $selectedVoucherId,
                false
            );
        } catch (ValidationException) {
            $selectedPromoId = null;
            $selectedVoucherId = null;
            $pricing = $this->pricingService->calculate(array_values($cartData['raw_lines']), $member, null, null, false);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'selected_promo_id' => $selectedPromoId,
                'selected_voucher_id' => $selectedVoucherId,
                'pricing' => [
                    'items' => $pricing['items'],
                    'subtotal' => (int) $pricing['subtotal'],
                    'discount_amount' => (int) $pricing['discount_amount'],
                    'bonus_points' => (int) ($pricing['bonus_points'] ?? 0),
                    'tax_rate' => (float) $pricing['tax_rate'],
                    'tax_amount' => (int) $pricing['tax_amount'],
                    'total_amount' => (int) $pricing['total_amount'],
                ],
            ]);
        }

        if (! $request->session()->has('checkout_client_request_id')) {
            $request->session()->put('checkout_client_request_id', (string) Str::uuid());
        }

        $clientRequestId = (string) $request->session()->get('checkout_client_request_id');
        $vueCheckoutProps = [
            'table' => [
                'label' => $table->label,
                'number' => $table->number,
            ],
            'member' => $member ? [
                'points_balance' => (int) $member->points_balance,
                'redeemable_rewards_count' => $redeemableRewardsCount,
            ] : null,
            'eligiblePromos' => $eligiblePromos->map(fn (Promotion $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'rule_label' => $p->rule_type?->label() ?? '',
                'description' => $p->description,
            ])->values()->all(),
            'activeVouchers' => $activeVouchers->map(fn ($v) => [
                'id' => $v->id,
                'reward_name' => $v->reward?->name ?? 'Voucher Reward',
                'voucher_code' => $v->voucher_code,
            ])->values()->all(),
            'initialPromoId' => $selectedPromoId,
            'initialVoucherId' => $selectedVoucherId,
            'initialPricing' => [
                'items' => $pricing['items'],
                'subtotal' => (int) $pricing['subtotal'],
                'discount_amount' => (int) $pricing['discount_amount'],
                'bonus_points' => (int) ($pricing['bonus_points'] ?? 0),
                'tax_rate' => (float) $pricing['tax_rate'],
                'tax_amount' => (int) $pricing['tax_amount'],
                'total_amount' => (int) $pricing['total_amount'],
            ],
            'initialForm' => [
                'customer_name' => (string) old('customer_name', $member ? (Auth::user()?->name ?? '') : ''),
                'customer_email' => (string) old('customer_email', $member ? (Auth::user()?->email ?? '') : ''),
                'customer_phone' => (string) old('customer_phone', $member ? (Auth::user()?->phone ?? '') : ''),
                'payment_method' => (string) old('payment_method', 'qris'),
            ],
            'clientRequestId' => $clientRequestId,
            'csrfToken' => csrf_token(),
            'routes' => [
                'checkoutPreview' => route('checkout.index'),
                'checkoutStore' => route('checkout.store'),
                'cart' => route('cart.index'),
                'login' => route('login', ['redirect' => 'checkout']),
                'loyalty' => route('member.loyalty', ['redirect' => 'checkout']),
            ],
        ];

        return view('customer.checkout', [
            'table' => $table,
            'cartData' => $cartData,
            'pricing' => $pricing,
            'member' => $member,
            'eligiblePromos' => $eligiblePromos,
            'activeVouchers' => $activeVouchers,
            'redeemableRewardsCount' => $redeemableRewardsCount,
            'selectedPromoId' => $selectedPromoId,
            'selectedVoucherId' => $selectedVoucherId,
            'clientRequestId' => $clientRequestId,
            'vueCheckoutProps' => $vueCheckoutProps,
        ]);
    }

    /**
     * POST /checkout — Creates Order (status Menunggu Pembayaran) idempotently.
     */
    public function placeOrder(Request $request): RedirectResponse
    {
        $table = $this->resolveSessionTable($request);
        if (! $table) {
            return redirect()->route('menu.index')->withErrors([
                'table' => 'QR meja tidak valid atau belum dipilih.',
            ]);
        }

        $clientRequestId = trim((string) $request->input('client_request_id', ''));
        if ($clientRequestId !== '') {
            $existingOrder = Order::query()->where('client_request_id', $clientRequestId)->first();
            if ($existingOrder) {
                return redirect()->route('order.payment', ['public_token' => $existingOrder->public_token])
                    ->with('toast_info', "Pesanan {$existingOrder->order_number} sudah dibuat sebelumnya.");
            }
        }

        $rawCart = (array) $request->session()->get('customer_cart', []);
        if (empty($rawCart)) {
            return redirect()->route('menu.index')->with('toast_error', 'Keranjang Anda kosong.');
        }

        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'min:2', 'max:80'],
            'customer_email' => ['required', 'email', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'promotion_id' => ['nullable', 'integer'],
            'reward_redemption_id' => ['nullable', 'integer'],
            'payment_method' => ['nullable', 'in:tunai,qris'],
            'client_request_id' => ['required', 'string', 'max:64'],
        ], [
            'customer_name.required' => 'Nama pemesan wajib diisi.',
            'customer_name.min' => 'Nama pemesan minimal 2 karakter.',
            'customer_email.required' => 'Alamat email wajib diisi untuk pengiriman invoice digital.',
            'customer_email.email' => 'Format alamat email tidak valid.',
        ]);

        $member = Auth::user()?->member;

        $order = $this->orderService->create([
            'client_request_id' => $validated['client_request_id'],
            'source' => 'qr',
            'table_id' => $table->id,
            'member_id' => $member?->id,
            'customer_name' => $validated['customer_name'],
            'customer_email' => $validated['customer_email'],
            'customer_phone' => $validated['customer_phone'] ?? ($member?->user?->phone),
            'items' => array_values($rawCart),
            'promotion_id' => ! empty($validated['promotion_id']) ? (int) $validated['promotion_id'] : null,
            'reward_redemption_id' => ! empty($validated['reward_redemption_id']) ? (int) $validated['reward_redemption_id'] : null,
            'payment_method' => $validated['payment_method'] ?? null,
        ]);

        // Track ownership in Guest/Member session
        $tracked = (array) $request->session()->get('tracked_order_tokens', []);
        if (! in_array($order->public_token, $tracked, true)) {
            $tracked[] = $order->public_token;
            $request->session()->put('tracked_order_tokens', $tracked);
        }
        $request->session()->put('current_order_token', $order->public_token);

        // Clear cart & reset idempotency token
        $request->session()->forget(['customer_cart', 'checkout_client_request_id']);

        return redirect()->route('order.payment', ['public_token' => $order->public_token])
            ->with('toast_success', "Pesanan {$order->order_number} berhasil dibuat. Silakan selesaikan pembayaran.");
    }

    /**
     * A7 Payment Selection & A8 Payment Status: /order/{public_token}/payment
     */
    public function paymentPage(Request $request, string $public_token): View|RedirectResponse
    {
        $order = $this->findAuthorizedOrderOr404($request, $public_token);

        if ($order->status->isPaidOrLater() || $order->status === OrderStatus::Dibatalkan) {
            return redirect()->route('order.track', ['public_token' => $order->public_token]);
        }

        // Expire stale QRIS if past window
        $this->paymentService->expireStaleQris();
        $order->load(['items', 'table', 'payments']);

        $latestPayment = $order->payments->first();
        $qrisSvg = null;

        if (
            $latestPayment
            && $latestPayment->method === PaymentMethod::Qris
            && $latestPayment->status === PaymentStatus::Pending
            && $latestPayment->qris_payload
        ) {
            try {
                $options = new QROptions([
                    'outputBase64' => false,
                    'addQuietzone' => true,
                ]);
                $qrisSvg = (new QRCode($options))->render($latestPayment->qris_payload);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('QRIS SVG render error', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return view('customer.payment', [
            'order' => $order,
            'latestPayment' => $latestPayment,
            'qrisSvg' => $qrisSvg,
        ]);
    }

    public function selectPaymentMethod(Request $request, string $public_token): RedirectResponse
    {
        $order = $this->findAuthorizedOrderOr404($request, $public_token);

        $validated = $request->validate([
            'payment_method' => ['required', 'in:tunai,qris'],
        ], [
            'payment_method.required' => 'Silakan pilih metode pembayaran (Tunai atau QRIS).',
            'payment_method.in' => 'Metode pembayaran hanya mendukung Tunai atau QRIS.',
        ]);

        $method = PaymentMethod::from($validated['payment_method']);
        $this->paymentService->selectPaymentMethod($order, $method);

        $label = $method === PaymentMethod::Qris ? 'QRIS' : 'Tunai di Kasir';

        return redirect()->route('order.payment', ['public_token' => $order->public_token])
            ->with('toast_success', "Metode pembayaran {$label} dipilih.");
    }

    /**
     * A9 Order Tracking & A10 Order Success: /order/{public_token}
     */
    public function trackOrder(Request $request, string $public_token): View
    {
        $order = $this->findAuthorizedOrderOr404($request, $public_token);
        $order->load(['items', 'table', 'payments', 'invoice.latestDelivery', 'statusHistories', 'promotion']);

        return view('customer.order-tracking', [
            'order' => $order,
        ]);
    }

    /**
     * JSON status polling endpoint (every 3–5s)
     */
    public function orderStatusJson(Request $request, string $public_token): JsonResponse
    {
        $this->paymentService->expireStaleQris();
        $order = $this->findAuthorizedOrderOr404($request, $public_token);
        $latestPayment = $order->latestPayment;

        return response()->json([
            'order_number' => $order->order_number,
            'order_code' => $order->order_code,
            'status' => $order->status->value,
            'is_paid' => $order->status->isPaidOrLater(),
            'payment_method' => $order->payment_method?->value,
            'payment_status' => $latestPayment?->status?->value,
            'expires_at' => $latestPayment?->expires_at?->toIso8601String(),
            'has_invoice' => $order->invoice()->exists(),
            'track_url' => route('order.track', ['public_token' => $order->public_token]),
        ]);
    }

    /**
     * Customer cancels own order while Menunggu Pembayaran (D10)
     */
    public function cancelOwnOrder(Request $request, string $public_token): RedirectResponse
    {
        $order = $this->findAuthorizedOrderOr404($request, $public_token);

        if ($order->status !== OrderStatus::MenungguPembayaran) {
            return back()->with('toast_error', 'Pesanan yang sudah dibayar tidak dapat dibatalkan sendiri. Silakan hubungi staf.');
        }

        $this->orderService->cancel($order, Auth::user(), 'Dibatalkan oleh pelanggan sebelum pembayaran', 'customer');

        return redirect()->route('order.track', ['public_token' => $order->public_token])
            ->with('toast_info', "Pesanan {$order->order_number} telah dibatalkan.");
    }

    /**
     * G HTML Digital Invoice View: /order/{public_token}/invoice
     */
    public function showInvoice(Request $request, string $public_token): View
    {
        $order = $this->findAuthorizedOrderOr404($request, $public_token);
        $invoice = $order->invoice()->with('deliveries')->firstOrFail();

        return view('customer.invoice', [
            'order' => $order->load(['items', 'table']),
            'invoice' => $invoice,
            'snapshot' => $invoice->snapshot ?? [],
        ]);
    }

    /**
     * G PDF Digital Invoice Download: /order/{public_token}/invoice.pdf
     */
    public function downloadInvoicePdf(Request $request, string $public_token): Response
    {
        $order = $this->findAuthorizedOrderOr404($request, $public_token);
        $invoice = $order->invoice()->firstOrFail();

        $binary = $this->invoiceService->renderPdfBinary($invoice);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$invoice->invoice_number.'.pdf"',
        ]);
    }

    /**
     * A16 Public & Member Promotion Page: /promotions (D13)
     */
    public function promotions(Request $request): View
    {
        $now = now();
        $table = $this->resolveSessionTable($request);
        $promotions = Promotion::query()
            ->where('is_active', true)
            ->where('rule_type', '!=', PromotionRuleType::ReturnTracking->value)
            ->orderBy('id')
            ->get();

        $member = Auth::user()?->member;
        $cartData = $this->getCartSummary($request);
        $hasCart = ((int) ($cartData['item_count'] ?? 0)) > 0;
        $cartSubtotal = (int) ($cartData['subtotal'] ?? 0);

        $promoIds = $promotions->pluck('id')->all();
        $totalUsagesByPromo = empty($promoIds)
            ? collect()
            : PromotionUsage::query()
                ->whereIn('promotion_id', $promoIds)
                ->selectRaw('promotion_id, COUNT(*) as aggregate')
                ->groupBy('promotion_id')
                ->pluck('aggregate', 'promotion_id');

        $promoMeta = [];

        if ($member) {
            $memberUsagesByPromo = empty($promoIds)
                ? collect()
                : PromotionUsage::query()
                    ->where('member_id', $member->id)
                    ->whereIn('promotion_id', $promoIds)
                    ->selectRaw('promotion_id, COUNT(*) as aggregate')
                    ->groupBy('promotion_id')
                    ->pluck('aggregate', 'promotion_id');

            foreach ($promotions as $promo) {
                $checkSubtotal = max((int) $promo->min_transaction, $cartSubtotal);
                $isMemberEligible = $this->promotionEngine->isEligible($promo, $member, $checkSubtotal, $now);
                $memberUsed = (int) ($memberUsagesByPromo[$promo->id] ?? 0);
                $totalUsed = (int) ($totalUsagesByPromo[$promo->id] ?? 0);
                $remainingMemberQuota = ($promo->per_member_limit !== null && $promo->per_member_limit > 0)
                    ? max(0, (int) $promo->per_member_limit - $memberUsed)
                    : null;

                $shortfall = ($isMemberEligible && $hasCart && $cartSubtotal < (int) $promo->min_transaction)
                    ? ((int) $promo->min_transaction - $cartSubtotal)
                    : 0;

                $ineligibleReason = null;
                if ($isMemberEligible && $hasCart && $shortfall === 0) {
                    $state = 'ready_checkout';
                    $sortTier = 1;
                } elseif ($isMemberEligible && ! $hasCart) {
                    $state = 'eligible_pick_menu';
                    $sortTier = 1;
                } elseif ($isMemberEligible && $shortfall > 0) {
                    $state = 'eligible_need_more';
                    $sortTier = 2;
                } else {
                    $state = 'ineligible';
                    if ($promo->per_member_limit !== null && $promo->per_member_limit > 0 && $memberUsed >= $promo->per_member_limit) {
                        $ineligibleReason = 'Kuota Pakai Anda Habis';
                        $sortTier = 4;
                    } elseif ($promo->usage_limit !== null && $promo->usage_limit > 0 && $totalUsed >= $promo->usage_limit) {
                        $ineligibleReason = 'Kuota Voucher Habis';
                        $sortTier = 4;
                    } elseif ($promo->ends_at && $now->gt($promo->ends_at)) {
                        $ineligibleReason = 'Periode Promo Berakhir';
                        $sortTier = 4;
                    } elseif ($promo->starts_at && $now->lt($promo->starts_at)) {
                        $ineligibleReason = 'Mulai '.$promo->starts_at->format('d M Y');
                        $sortTier = 3;
                    } else {
                        $ineligibleReason = 'Belum Memenuhi Kriteria';
                        $sortTier = 3;
                    }
                }

                $promoMeta[$promo->id] = [
                    'state' => $state,
                    'sort_tier' => $sortTier,
                    'is_member_eligible' => $isMemberEligible,
                    'shortfall' => $shortfall,
                    'member_used' => $memberUsed,
                    'remaining_member_quota' => $remainingMemberQuota,
                    'ineligible_reason' => $ineligibleReason,
                ];
            }

            $promotions = $promotions->sortBy(function (Promotion $promo) use ($promoMeta, $cartSubtotal, $hasCart) {
                $meta = $promoMeta[$promo->id];
                $referenceSubtotal = $hasCart && $cartSubtotal > 0
                    ? max($cartSubtotal, (int) $promo->min_transaction)
                    : max(50000, (int) $promo->min_transaction);
                $estimatedBenefit = $promo->benefit_type === 'bonus_points'
                    ? ((int) $promo->benefit_value * 100)
                    : $promo->calculateDiscount($referenceSubtotal);

                return [
                    $meta['sort_tier'],
                    $meta['shortfall'],
                    (int) $promo->min_transaction,
                    -$estimatedBenefit,
                    (int) $promo->id,
                ];
            })->values();

            $eligibleIds = collect($promoMeta)
                ->filter(fn (array $m) => $m['is_member_eligible'])
                ->keys()
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        } else {
            $promotions = $promotions->sortBy(function (Promotion $promo) use ($totalUsagesByPromo, $now) {
                $totalUsed = (int) ($totalUsagesByPromo[$promo->id] ?? 0);
                $quotaExhausted = $promo->usage_limit !== null && $promo->usage_limit > 0 && $totalUsed >= $promo->usage_limit;
                $outOfWindow = ($promo->starts_at && $now->lt($promo->starts_at)) || ($promo->ends_at && $now->gt($promo->ends_at));
                $guestTier = ($quotaExhausted || $outOfWindow) ? 2 : 1;

                return [
                    $guestTier,
                    (int) $promo->min_transaction,
                    (int) $promo->id,
                ];
            })->values();

            $eligibleIds = [];
        }

        return view('customer.promotions', [
            'table' => $table,
            'promotions' => $promotions,
            'promoMeta' => $promoMeta,
            'member' => $member,
            'eligibleIds' => $eligibleIds,
            'cartSummary' => $cartData,
        ]);
    }

    protected function resolveSessionTable(Request $request): ?DiningTable
    {
        $tableId = $request->session()->get('qr_table_id');
        if (! $tableId) {
            return null;
        }

        $table = DiningTable::query()->whereKey($tableId)->where('is_active', true)->first();
        if (! $table || $table->qr_token !== $request->session()->get('qr_token')) {
            $request->session()->forget(['qr_table_id', 'qr_table_number', 'qr_table_label', 'qr_token']);

            return null;
        }

        return $table;
    }

    protected function getCartSummary(Request $request): array
    {
        $rawCart = (array) $request->session()->get('customer_cart', []);
        if (empty($rawCart)) {
            return [
                'raw_lines' => [],
                'lines' => [],
                'item_count' => 0,
                'subtotal' => 0,
                'tax_rate' => (float) Setting::getValue('tax_rate', 0),
                'tax_amount' => 0,
                'total_amount' => 0,
                'has_unavailable' => false,
            ];
        }

        $productIds = collect($rawCart)->pluck('product_id')->unique()->all();
        $products = Product::query()->with('category')->whereIn('id', $productIds)->get()->keyBy('id');

        $lines = [];
        $itemCount = 0;
        $subtotal = 0;
        $hasUnavailable = false;
        $cartMutated = false;

        foreach ($rawCart as $key => $row) {
            $product = $products->get((int) ($row['product_id'] ?? 0));
            if (! $product || ! $product->is_active || ! ($product->category?->is_active ?? false)) {
                // Auto-prune deleted/inactive products so user is never trapped on /cart
                unset($rawCart[$key]);
                $cartMutated = true;
                continue;
            }

            $available = (bool) $product->is_available;
            if (! $available) {
                $hasUnavailable = true;
            }

            $qty = max(1, (int) ($row['quantity'] ?? 1));
            $lineTotal = (int) $product->price * $qty;

            if ($available) {
                $itemCount += $qty;
                $subtotal += $lineTotal;
            }

            $lines[] = [
                'line_key' => $key,
                'product' => $product,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'image_url' => $product->imageUrl(),
                'unit_price' => (int) $product->price,
                'quantity' => $qty,
                'note' => $row['note'] ?? null,
                'line_total' => $lineTotal,
                'is_available' => $available,
            ];
        }

        if ($cartMutated) {
            $request->session()->put('customer_cart', $rawCart);
        }

        $taxRate = max(0.0, (float) Setting::getValue('tax_rate', 0));
        $taxAmount = $taxRate > 0 ? (int) round($subtotal * ($taxRate / 100)) : 0;

        return [
            'raw_lines' => $rawCart,
            'lines' => $lines,
            'item_count' => $itemCount,
            'subtotal' => $subtotal,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total_amount' => $subtotal + $taxAmount,
            'has_unavailable' => $hasUnavailable,
        ];
    }

    protected function serializeCartForVue(array $cartData): array
    {
        return [
            'lines' => collect($cartData['lines'] ?? [])->map(fn (array $line) => [
                'line_key' => (string) $line['line_key'],
                'product_id' => (int) $line['product_id'],
                'product_name' => (string) $line['product_name'],
                'image_url' => $line['image_url'] ?? null,
                'unit_price' => (int) $line['unit_price'],
                'quantity' => (int) $line['quantity'],
                'note' => $line['note'] ?? '',
                'line_total' => (int) $line['line_total'],
                'is_available' => (bool) $line['is_available'],
            ])->values()->all(),
            'item_count' => (int) ($cartData['item_count'] ?? 0),
            'subtotal' => (int) ($cartData['subtotal'] ?? 0),
            'tax_rate' => (float) ($cartData['tax_rate'] ?? 0),
            'tax_amount' => (int) ($cartData['tax_amount'] ?? 0),
            'total_amount' => (int) ($cartData['total_amount'] ?? 0),
            'has_unavailable' => (bool) ($cartData['has_unavailable'] ?? false),
        ];
    }

    /**
     * Section 5.3: Every order/invoice lookup is scoped by ownership.
     * Returns 404 (not 403) for other customers' resources to avoid enumeration.
     */
    protected function findAuthorizedOrderOr404(Request $request, string $publicToken): Order
    {
        $order = Order::query()->where('public_token', $publicToken)->firstOrFail();

        $user = Auth::user();
        if ($user && $user->can('orders.view')) {
            return $order;
        }

        // If the order belongs to a registered Member, only that Member can access it
        if ($order->member_id !== null) {
            if ($user && $user->member && $user->member->id === $order->member_id) {
                return $order;
            }
            abort(404);
        }

        // For Guest orders (member_id is null): if a different Member is logged in and doesn't have the token in session, 404
        $trackedTokens = (array) $request->session()->get('tracked_order_tokens', []);
        if ($user && $user->hasRole('member') && ! in_array($publicToken, $trackedTokens, true)) {
            abort(404);
        }

        return $order;
    }
}
