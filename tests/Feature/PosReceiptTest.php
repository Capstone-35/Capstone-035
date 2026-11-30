<?php

namespace Tests\Feature;

use App\Domain\Ordering\OrderService;
use App\Domain\Payment\PaymentService;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\BaseConfigSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PosReceiptTest extends TestCase
{
    use RefreshDatabase;

    protected DiningTable $table;
    protected Product $product;
    protected User $kasir;
    protected User $kitchen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, BaseConfigSeeder::class]);

        $this->table = DiningTable::create([
            'number' => '05',
            'label' => 'Meja 05',
            'qr_token' => 'qr_table_05_receipt_test',
            'is_active' => true,
        ]);

        $category = Category::create([
            'name' => 'Espresso',
            'slug' => 'espresso',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Cafe Latte',
            'slug' => 'cafe-latte',
            'price' => 26000,
            'is_active' => true,
            'is_available' => true,
        ]);

        $this->kasir = User::factory()->create(['name' => 'Budi Kasir']);
        $this->kasir->assignRole('kasir');

        $this->kitchen = User::factory()->create(['name' => 'Sari Barista']);
        $this->kitchen->assignRole('kitchen');
    }

    protected function createPaidCashOrder(): Order
    {
        $order = app(OrderService::class)->create([
            'client_request_id' => (string) Str::uuid(),
            'source' => 'pos',
            'table_id' => $this->table->id,
            'customer_name' => 'Rina Kusuma',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 2,
                    'note' => 'Less ice',
                ],
            ],
            'payment_method' => 'tunai',
            'created_by' => $this->kasir->id,
        ]);

        return app(PaymentService::class)->confirmCash($order, $this->kasir, 100000);
    }

    public function test_kasir_can_view_print_receipt_button_and_thermal_receipt(): void
    {
        $order = $this->createPaidCashOrder();

        $detailResponse = $this->actingAs($this->kasir)
            ->get(route('pos.orders.show', ['order' => $order->order_number]));

        $detailResponse->assertOk();
        $detailResponse->assertSee('Cetak Struk');
        $detailResponse->assertSee(route('pos.orders.receipt', ['order' => $order->order_number, 'autoprint' => 1]), false);

        $receiptResponse = $this->actingAs($this->kasir)
            ->get(route('pos.orders.receipt', ['order' => $order->order_number, 'paper' => 58]));

        $receiptResponse->assertOk();
        $receiptResponse->assertSee($order->order_number);
        $receiptResponse->assertSee($order->order_code);
        $receiptResponse->assertSee('Cafe Latte');
        $receiptResponse->assertSee('Less ice');
        $receiptResponse->assertSee('STRUK PEMBAYARAN • LUNAS');
        $receiptResponse->assertSee('Tunai Diterima');
        $receiptResponse->assertSee('Kembalian');
        $receiptResponse->assertSee('size: 58mm auto;', false);
    }

    public function test_non_pos_role_cannot_access_physical_receipt_route(): void
    {
        $order = $this->createPaidCashOrder();

        $this->get(route('pos.orders.receipt', ['order' => $order->order_number]))
            ->assertRedirect();

        $this->actingAs($this->kitchen)
            ->get(route('pos.orders.receipt', ['order' => $order->order_number]))
            ->assertForbidden();
    }
}
