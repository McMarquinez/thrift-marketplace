<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentOptionsTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::query()->create(['key' => 'shipping_fee', 'value' => '120', 'type' => 'integer']);
        $this->customer = User::factory()->create(['email' => 'nina@example.com']);
    }

    public function test_cash_order_for_local_delivery_is_confirmed_and_takes_stock(): void
    {
        $product = $this->makeProduct(['stock_quantity' => 2]);

        $this->actingAs($this->customer)
            ->postJson('/checkout', $this->payload($product, ['delivery_method' => 'local_delivery', 'payment_method' => 'cod']))
            ->assertCreated()
            ->assertJsonPath('data.status', Order::STATUS_PROCESSING)
            ->assertJsonPath('data.payment_method', 'cod')
            ->assertJsonPath('data.payment_status', 'pending')
            ->assertJsonPath('data.expires_at', null);

        $this->assertSame(1, $product->fresh()->stock_quantity);
    }

    public function test_cash_is_refused_for_shipped_orders(): void
    {
        $product = $this->makeProduct();

        $this->actingAs($this->customer)
            ->postJson('/checkout', $this->payload($product, ['delivery_method' => 'shipping', 'payment_method' => 'cod']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('payment_method');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_storefront_checkout_only_accepts_cash_or_gcash(): void
    {
        $product = $this->makeProduct();

        $this->actingAs($this->customer)
            ->postJson('/checkout', $this->payload($product, ['payment_method' => 'bank_transfer']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('payment_method');
    }

    public function test_handing_over_a_cash_order_records_the_cash_without_taking_stock_twice(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->makeProduct(['stock_quantity' => 2]);

        $this->actingAs($this->customer)
            ->postJson('/checkout', $this->payload($product, ['delivery_method' => 'pickup', 'shipping_address' => null, 'payment_method' => 'cod']))
            ->assertCreated();
        $order = Order::query()->firstOrFail();

        foreach ([Order::STATUS_PROCESSING, Order::STATUS_PACKED, Order::STATUS_SHIPPED] as $from) {
            $this->actingAs($admin, backpack_guard_name())
                ->post("/admin/order/{$order->id}/advance", ['from' => $from])
                ->assertRedirect();
        }

        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame('paid', $order->payments()->latest('id')->first()->status);
        $this->assertSame(1, $product->fresh()->stock_quantity);
    }

    public function test_customer_uploads_gcash_proof_and_admin_can_open_it(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $product = $this->makeProduct(['price' => 500]);

        $this->actingAs($this->customer)
            ->postJson('/checkout', $this->payload($product, ['delivery_method' => 'shipping', 'payment_method' => 'gcash']))
            ->assertCreated()
            ->assertJsonPath('data.status', Order::STATUS_PENDING_PAYMENT);
        $order = Order::query()->firstOrFail();

        $this->actingAs($this->customer)
            ->get('/order-confirmation?order_number='.$order->order_number)
            ->assertOk()
            ->assertSee('Pay manually via GCash')
            ->assertSee('₱620', false);

        $this->actingAs($this->customer)
            ->post("/orders/{$order->order_number}/payment-proof", [
                'amount' => '620',
                'paid_on' => now()->toDateString(),
                'reference_number' => '1234 567 890123',
                'proof' => UploadedFile::fake()->image('receipt.png'),
            ])
            ->assertRedirect('/order-confirmation?order_number='.$order->order_number);

        $order->refresh();
        $payment = $order->payments()->latest('id')->first();
        $this->assertNull($order->expires_at, 'Items stay held while the shop checks the proof.');
        $this->assertSame('1234567890123', $payment->reference_number);
        $this->assertSame('620.00', (string) $payment->proof_amount);
        Storage::disk('local')->assertExists($payment->proof_path);

        $this->actingAs($this->customer)
            ->get('/order-confirmation?order_number='.$order->order_number)
            ->assertSee('Payment proof received');

        $this->actingAs($admin, backpack_guard_name())
            ->get("/admin/payment/{$payment->id}/proof")
            ->assertOk();
        $this->actingAs($admin, backpack_guard_name())
            ->get('/admin/process-orders?stage=payment')
            ->assertOk()
            ->assertSee('View proof')
            ->assertSee('data-bs-target="#proofModal"', false)
            ->assertSee('id="proofModal"', false)
            ->assertDontSee('target="_blank" rel="noopener"><i class="la la-image"></i> View proof', false)
            // Confirms use our modal, never the browser's confirm().
            ->assertSee('data-confirm-title="Mark '.$order->order_number.' as paid?"', false)
            ->assertDontSee('return confirm(', false);

        $this->actingAs($admin, backpack_guard_name())
            ->get('/admin/order')
            ->assertOk()
            ->assertDontSee('return confirm(', false);
    }

    public function test_customer_cannot_upload_proof_for_someone_elses_order(): void
    {
        Storage::fake('local');
        $product = $this->makeProduct();

        $this->actingAs($this->customer)
            ->postJson('/checkout', $this->payload($product, ['payment_method' => 'gcash']))
            ->assertCreated();
        $order = Order::query()->firstOrFail();

        $this->actingAs(User::factory()->create())
            ->post("/orders/{$order->order_number}/payment-proof", [
                'amount' => '300',
                'paid_on' => now()->toDateString(),
                'proof' => UploadedFile::fake()->image('receipt.png'),
            ])
            ->assertNotFound();
    }

    public function test_admin_uploads_and_removes_the_gcash_qr(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, backpack_guard_name())
            ->post('/admin/payment-settings', [
                'gcash_number' => '09171234567',
                'gcash_account_name' => 'Shop Owner',
                'gcash_qr' => UploadedFile::fake()->image('qr.png', 300, 300),
            ])
            ->assertRedirect();

        $path = Setting::query()->where('key', 'gcash_qr_path')->value('value');
        Storage::disk('public')->assertExists($path);
        $this->assertSame('09171234567', Setting::query()->where('key', 'gcash_number')->value('value'));

        $this->actingAs($admin, backpack_guard_name())
            ->get('/admin/payment-settings')
            ->assertOk()
            ->assertSee('Replace QR image')
            ->assertSee('09171234567');

        $this->actingAs($this->customer)->get('/cart')->assertOk()->assertSee('Cash on delivery');

        $this->actingAs($admin, backpack_guard_name())
            ->post('/admin/payment-settings', ['remove_qr' => '1'])
            ->assertRedirect();

        Storage::disk('public')->assertMissing($path);
        $this->assertSame('', (string) Setting::query()->where('key', 'gcash_qr_path')->value('value'));
    }

    private function makeProduct(array $overrides = []): Product
    {
        $category = Category::query()->firstOrCreate(['slug' => 'beauty'], ['name' => 'Beauty', 'is_active' => true]);

        return Product::query()->create(array_merge([
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Sample serum',
            'slug' => 'sample-serum-'.uniqid(),
            'price' => 300,
            'stock_quantity' => 3,
            'condition' => 'new',
            'status' => Product::STATUS_PUBLISHED,
            'category_id' => $category->id,
        ], $overrides));
    }

    private function payload(Product $product, array $overrides = []): array
    {
        return array_merge([
            'customer_name' => 'Neighbor Nina',
            'customer_email' => 'nina@example.com',
            'customer_phone' => '09170000000',
            'delivery_method' => 'local_delivery',
            'shipping_address' => 'Blk 2 Lot 4',
            'payment_method' => 'gcash',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $overrides);
    }
}
