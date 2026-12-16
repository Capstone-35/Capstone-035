<?php

namespace Tests\Feature;

use App\Domain\Invoice\InvoiceService;
use App\Domain\Ordering\OrderService;
use App\Domain\Ordering\OrderStateMachine;
use App\Domain\Payment\PaymentService;
use App\Enums\InvoiceDeliveryStatus;
use App\Enums\OrderStatus;
use App\Jobs\SendInvoiceDeliveryJob;
use App\Mail\InvoiceDigitalMail;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\InvoiceDelivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\BaseConfigSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected DiningTable $table;
    protected Product $product;
    protected User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, BaseConfigSeeder::class]);

        $this->table = DiningTable::create([
            'number' => '04',
            'label' => 'Meja 04',
            'qr_token' => 'qr_invoice_table_04',
            'is_active' => true,
        ]);

        $category = Category::create([
            'name' => 'Signature Coffee',
            'slug' => 'signature-coffee',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Caramel Macchiato',
            'slug' => 'caramel-macchiato',
            'price' => 32000,
            'is_active' => true,
            'is_available' => true,
        ]);

        $this->kasir = User::factory()->create();
        $this->kasir->assignRole('kasir');
    }

    protected function createPaidOrder(): Order
    {
        $orderService = app(OrderService::class);
        $order = $orderService->create([
            'client_request_id' => (string) Str::uuid(),
            'source' => 'qr',
            'table_id' => $this->table->id,
            'customer_name' => 'Bambang Sudiro',
            'customer_email' => 'bambang@example.com',
            'customer_phone' => '081234567899',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 1,
                    'note' => null,
                ],
            ],
            'payment_method' => 'tunai',
        ]);

        $paymentService = app(PaymentService::class);
        return $paymentService->confirmCash($order, $this->kasir, 40000);
    }

    public function test_invoice_automatically_generated_when_order_paid(): void
    {
        $order = $this->createPaidOrder();

        $this->assertEquals(OrderStatus::Dibayar, $order->status);

        $invoice = Invoice::where('order_id', $order->id)->first();
        $this->assertNotNull($invoice);
        $this->assertStringStartsWith('INV-774-', $invoice->invoice_number);
        $this->assertEquals('Bambang Sudiro', $invoice->snapshot['customer_name']);
        $this->assertEquals('bambang@example.com', $invoice->snapshot['customer_email']);
        $this->assertEquals(35200, $invoice->snapshot['total_amount']);
    }

    public function test_invoice_delivery_failure_leaves_order_status_intact(): void
    {
        $order = $this->createPaidOrder();
        $invoice = Invoice::where('order_id', $order->id)->first();
        $this->assertNotNull($invoice);

        // Simulate a delivery failure
        $delivery = InvoiceDelivery::create([
            'invoice_id' => $invoice->id,
            'channel' => 'email',
            'recipient' => 'invalid-email-address',
            'status' => InvoiceDeliveryStatus::Pending,
            'attempt_no' => 1,
            'triggered_by' => 'system',
        ]);

        // Mark failed after 3 attempts
        $delivery->update([
            'attempt_no' => 3,
            'status' => InvoiceDeliveryStatus::Failed,
            'error_message' => 'Connection timeout to SMTP gateway',
        ]);

        $this->assertEquals(InvoiceDeliveryStatus::Failed, $delivery->fresh()->status);
        $this->assertEquals(3, $delivery->fresh()->attempt_no);

        // NFR-07: Order status remains Dibayar, never modified or cancelled
        $this->assertEquals(OrderStatus::Dibayar, $order->fresh()->status);
    }

    public function test_pos_kasir_can_resend_invoice(): void
    {
        $order = $this->createPaidOrder();
        $invoice = Invoice::where('order_id', $order->id)->first();

        $response = $this->actingAs($this->kasir)->post("/pos/invoices/{$invoice->id}/resend", [
            'channel' => 'email',
            'recipient' => 'new_email@example.com',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('invoice_deliveries', [
            'invoice_id' => $invoice->id,
            'recipient' => 'new_email@example.com',
            'channel' => 'email',
        ]);
    }

    public function test_customer_can_view_invoice_page(): void
    {
        $order = $this->createPaidOrder();

        $response = $this->withSession([
            'tracked_order_tokens' => [$order->public_token],
        ])->get("/order/{$order->public_token}/invoice");

        $response->assertStatus(200);
        $response->assertSee('Invoice Digital');
        $response->assertSee($order->order_number);
        $response->assertSee('Caramel Macchiato');
        $response->assertSee('Unduh PDF');
        $response->assertDontSee('window.print()', false);
    }

    public function test_email_invoice_sends_html_mailable_with_pdf_attachment(): void
    {
        Mail::fake();

        $order = $this->createPaidOrder();
        $invoice = Invoice::where('order_id', $order->id)->firstOrFail();

        Mail::assertSent(InvoiceDigitalMail::class, function (InvoiceDigitalMail $mail) use ($order, $invoice) {
            $mail->assertTo('bambang@example.com');
            $mail->assertHasSubject("Invoice Digital {$invoice->invoice_number} — 774 HUB");
            $mail->assertSeeInHtml($order->order_number);
            $mail->assertSeeInHtml($order->order_code);
            $mail->assertSeeInHtml('Caramel Macchiato');
            $mail->assertDontSeeInHtml('http://localhost');
            $mail->assertSeeInText($order->order_number);
            $mail->assertSeeInText('Caramel Macchiato');

            $attachments = $mail->attachments();
            $this->assertCount(1, $attachments);
            $this->assertSame("{$invoice->invoice_number}.pdf", $attachments[0]->as);

            return true;
        });
    }

    public function test_paid_order_with_email_and_phone_dispatches_both_email_and_whatsapp(): void
    {
        Mail::fake();

        $order = $this->createPaidOrder();
        $invoice = Invoice::where('order_id', $order->id)->firstOrFail();

        $this->assertDatabaseHas('invoice_deliveries', [
            'invoice_id' => $invoice->id,
            'channel' => 'email',
            'recipient' => 'bambang@example.com',
            'status' => InvoiceDeliveryStatus::Sent->value,
        ]);

        $this->assertDatabaseHas('invoice_deliveries', [
            'invoice_id' => $invoice->id,
            'channel' => 'whatsapp',
            'recipient' => '081234567899',
            'status' => InvoiceDeliveryStatus::Sent->value,
        ]);
    }

    public function test_fonnte_whatsapp_driver_sends_formatted_bubble_chat_receipt(): void
    {
        Mail::fake();
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => true,
                'id' => ['99887766'],
                'detail' => 'success! message in queue',
            ], 200),
        ]);

        config([
            'services.whatsapp.driver' => 'fonnte',
            'services.whatsapp.sender' => '083128848371',
            'services.whatsapp.api_url' => 'https://api.fonnte.com/send',
            'services.whatsapp.token' => 'test-fonnte-device-token',
            'services.whatsapp.country_code' => '62',
        ]);

        $order = $this->createPaidOrder();
        $invoice = Invoice::where('order_id', $order->id)->firstOrFail();

        Http::assertSent(function ($request) use ($order, $invoice) {
            $body = $request->data();

            return $request->url() === 'https://api.fonnte.com/send'
                && $request->hasHeader('Authorization', 'test-fonnte-device-token')
                && ($body['target'] ?? null) === '6281234567899'
                && str_contains((string) ($body['message'] ?? ''), '*INVOICE DIGITAL — 774 HUB*')
                && str_contains((string) ($body['message'] ?? ''), $invoice->invoice_number)
                && str_contains((string) ($body['message'] ?? ''), $order->order_number)
                && str_contains((string) ($body['message'] ?? ''), "*{$order->order_code}*")
                && str_contains((string) ($body['message'] ?? ''), 'Caramel Macchiato')
                && ! str_contains((string) ($body['message'] ?? ''), 'localhost');
        });

        $this->assertDatabaseHas('invoice_deliveries', [
            'invoice_id' => $invoice->id,
            'channel' => 'whatsapp',
            'status' => InvoiceDeliveryStatus::Sent->value,
            'provider_message_id' => 'WA-FONNTE-99887766',
        ]);
    }

    public function test_fonnte_whatsapp_failure_retries_three_times_and_keeps_order_dibayar(): void
    {
        Mail::fake();
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => false,
                'reason' => 'device disconnected',
            ], 200),
        ]);

        config([
            'services.whatsapp.driver' => 'fonnte',
            'services.whatsapp.token' => 'test-fonnte-device-token',
        ]);

        $order = $this->createPaidOrder();
        $invoice = Invoice::where('order_id', $order->id)->firstOrFail();

        $waDelivery = InvoiceDelivery::where('invoice_id', $invoice->id)
            ->where('channel', 'whatsapp')
            ->firstOrFail();

        $this->assertEquals(InvoiceDeliveryStatus::Failed, $waDelivery->status);
        $this->assertEquals(3, $waDelivery->attempt_no);
        $this->assertStringContainsString('device disconnected', (string) $waDelivery->error_message);
        $this->assertEquals(OrderStatus::Dibayar, $order->fresh()->status);
    }
}
