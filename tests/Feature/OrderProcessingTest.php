<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderProcessingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_next_step_walks_an_order_from_payment_to_completed(): void
    {
        $product = $this->product(['stock_quantity' => 3]);
        $order = $this->placeOrder($product, 'local_delivery');

        $expected = [
            [Order::STATUS_PAID, 'pending'],
            [Order::STATUS_PACKED, 'processing'],
            [Order::STATUS_SHIPPED, 'shipped'],
            [Order::STATUS_COMPLETED, 'delivered'],
        ];

        foreach ($expected as [$status, $shipping]) {
            $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => $order->fresh()->status])->assertRedirect();
            $order->refresh();
            $this->assertSame($status, $order->status);
            if ($status !== Order::STATUS_PAID) {
                $this->assertSame($shipping, $order->shipping_status);
            }
        }

        $this->assertSame(2, $product->fresh()->stock_quantity, 'stock taken once, when paid');
        $this->assertNull(OrderWorkflow::nextStep($order));
    }

    public function test_a_stale_click_does_not_skip_a_step(): void
    {
        $order = $this->placeOrder($this->product(), 'pickup');
        $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => 'pending_payment']);

        // Same button clicked again from an old page.
        $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => 'pending_payment'])->assertRedirect();

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
    }

    public function test_step_labels_follow_the_delivery_method(): void
    {
        $order = new Order(['status' => Order::STATUS_PACKED, 'delivery_method' => 'pickup']);
        $this->assertSame('Ready for pickup', OrderWorkflow::nextStep($order)['label']);

        $order->delivery_method = 'local_delivery';
        $this->assertSame('Out for delivery', OrderWorkflow::nextStep($order)['label']);

        $order->delivery_method = 'shipping';
        $this->assertSame('Mark shipped', OrderWorkflow::nextStep($order)['label']);

        $order->status = Order::STATUS_SHIPPED;
        $order->delivery_method = 'pickup';
        $this->assertSame('Picked up', OrderWorkflow::nextStep($order)['label']);
        $this->assertSame('Ready for pickup', OrderWorkflow::stageLabel($order));
    }

    public function test_cancelling_a_paid_order_restocks_items_and_takes_back_points(): void
    {
        $customer = User::factory()->create();
        $product = $this->product(['price' => 1000, 'stock_quantity' => 2]);
        $order = $this->placeOrder($product, 'local_delivery', $customer);
        $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => 'pending_payment']);
        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertSame(10.0, $customer->loyaltyBalance()); // ₱1,000 at 1 point per ₱100

        $this->asAdmin()->post("/admin/order/{$order->id}/cancel")->assertRedirect();

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(Order::CANCELLED_BY_SHOP, $order->fresh()->cancelled_by);
        $this->assertSame(2, $product->fresh()->stock_quantity);
        $this->assertSame(0.0, $customer->loyaltyBalance());

        // Cancelling twice doesn't restock twice.
        $this->asAdmin()->post("/admin/order/{$order->id}/cancel");
        $this->assertSame(2, $product->fresh()->stock_quantity);
    }

    public function test_cancelling_an_unpaid_order_just_releases_it(): void
    {
        $product = $this->product(['stock_quantity' => 1]);
        $order = $this->placeOrder($product, 'pickup');

        $this->asAdmin()->post("/admin/order/{$order->id}/cancel")->assertRedirect();

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(1, $product->fresh()->stock_quantity);
    }

    public function test_shipped_orders_cannot_be_cancelled(): void
    {
        $order = $this->placeOrder($this->product(), 'local_delivery');
        $order->update(['status' => Order::STATUS_SHIPPED]);

        $this->asAdmin()->post("/admin/order/{$order->id}/cancel")->assertRedirect();

        $this->assertSame(Order::STATUS_SHIPPED, $order->fresh()->status);
    }

    public function test_process_page_groups_orders_by_stage(): void
    {
        $paid = $this->placeOrder($this->product(), 'pickup');
        $paid->update(['status' => Order::STATUS_PAID, 'payment_status' => 'paid']);
        $waiting = $this->placeOrder($this->product(), 'local_delivery');

        $this->asAdmin()->get('/admin/process-orders?stage=payment')
            ->assertOk()
            ->assertSee($waiting->order_number)
            ->assertDontSee($paid->order_number)
            ->assertSee('Mark selected as paid');

        $this->asAdmin()->get('/admin/process-orders?stage=pack')
            ->assertOk()
            ->assertSee($paid->order_number)
            ->assertSee('Mark packed');
    }

    public function test_process_page_opens_the_first_stage_with_work(): void
    {
        $order = $this->placeOrder($this->product(), 'pickup');
        $order->update(['status' => Order::STATUS_PACKED]);

        $this->asAdmin()->get('/admin/process-orders')->assertOk()->assertSee($order->order_number)->assertSee('Ready for pickup');
    }

    public function test_bulk_moves_ticked_orders_and_skips_ones_already_moved(): void
    {
        $a = $this->placeOrder($this->product(), 'pickup');
        $b = $this->placeOrder($this->product(), 'local_delivery');
        $c = $this->placeOrder($this->product(), 'shipping');
        foreach ([$a, $b, $c] as $order) {
            $order->update(['status' => Order::STATUS_PAID]);
        }
        $c->update(['status' => Order::STATUS_PACKED]); // someone already packed it

        $this->asAdmin()->post('/admin/process-orders/advance', [
            'stage' => 'pack',
            'orders' => [$a->id, $b->id, $c->id],
        ])->assertRedirect(route('admin.process-orders', ['stage' => 'pack']));

        $this->assertSame(Order::STATUS_PACKED, $a->fresh()->status);
        $this->assertSame(Order::STATUS_PACKED, $b->fresh()->status);
        $this->assertSame(Order::STATUS_PACKED, $c->fresh()->status, 'not pushed past packed');
    }

    public function test_bulk_mark_paid_finalizes_stock_and_earns_points(): void
    {
        $customer = User::factory()->create();
        $product = $this->product(['price' => 200, 'stock_quantity' => 5]);
        $a = $this->placeOrder($product, 'pickup', $customer);
        $b = $this->placeOrder($product, 'pickup', $customer);

        $this->asAdmin()->post('/admin/process-orders/advance', ['stage' => 'payment', 'orders' => [$a->id, $b->id]]);

        $this->assertSame(Order::STATUS_PAID, $a->fresh()->status);
        $this->assertSame(Order::STATUS_PAID, $b->fresh()->status);
        $this->assertSame(3, $product->fresh()->stock_quantity);
        $this->assertSame(2, LoyaltyTransaction::query()->where('type', 'earn')->count());
    }

    public function test_bulk_needs_at_least_one_order(): void
    {
        $this->asAdmin()->post('/admin/process-orders/advance', ['stage' => 'pack', 'orders' => []])
            ->assertSessionHasErrors('orders');
    }

    public function test_orders_list_links_to_processing(): void
    {
        $this->asAdmin()->get('/admin/order')->assertOk()->assertSee('Process orders');
    }

    public function test_orders_list_rows_show_stage_and_next_step_button(): void
    {
        $order = $this->placeOrder($this->product(), 'pickup');
        $order->update(['status' => Order::STATUS_PACKED]);

        $rows = collect($this->asAdmin()->postJson('/admin/order/search', ['start' => 0, 'length' => 10])->assertOk()->json('data'))
            ->flatten()
            ->implode(' ');
        $rows = html_entity_decode($rows);

        $this->assertStringContainsString('Packed · to hand over', $rows);
        $this->assertStringContainsString('Ready for pickup', $rows);
        $this->assertStringContainsString(route('admin.order.advance', ['id' => $order->id]), $rows);
    }

    public function test_customers_cannot_reach_processing(): void
    {
        $order = $this->placeOrder($this->product(), 'pickup');
        $customer = User::factory()->create();

        $this->actingAs($customer, backpack_guard_name())->get('/admin/process-orders')->assertRedirect(backpack_url('login'));
        $this->actingAs($customer, backpack_guard_name())->post("/admin/order/{$order->id}/advance")->assertRedirect(backpack_url('login'));

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
    }

    public function test_admin_can_print_a_receipt_without_the_customer_phone(): void
    {
        $order = $this->placeOrder($this->product(['name' => 'Vintage denim jacket']), 'local_delivery');

        $this->asAdmin()->get('/admin/process-orders?stage=payment')
            ->assertOk()
            ->assertSee(route('admin.order.receipt', ['id' => $order->id]), false);

        $this->asAdmin()->get("/admin/order/{$order->id}/receipt")
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Vintage denim jacket')
            ->assertSee('Neighbor Nina')
            ->assertSee('Blk 2 Lot 4')
            ->assertSee('size: 80mm auto', false)
            ->assertDontSee('09170000000');
    }

    public function test_guests_cannot_open_a_receipt(): void
    {
        $order = $this->placeOrder($this->product(), 'pickup');

        $this->get("/admin/order/{$order->id}/receipt")->assertRedirect();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin, backpack_guard_name());
    }

    private function product(array $overrides = []): Product
    {
        $category = Category::query()->firstOrCreate(['slug' => 'beauty'], ['name' => 'Beauty', 'is_active' => true]);

        return Product::query()->create(array_merge([
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Sample serum',
            'slug' => 'sample-'.uniqid(),
            'price' => 300,
            'stock_quantity' => 3,
            'condition' => 'new',
            'status' => Product::STATUS_PUBLISHED,
            'category_id' => $category->id,
        ], $overrides));
    }

    private function placeOrder(Product $product, string $delivery, ?User $customer = null): Order
    {
        $payload = [
            'customer_name' => 'Neighbor Nina',
            'customer_email' => 'nina@example.com',
            'customer_phone' => '09170000000',
            'shipping_address' => 'Blk 2 Lot 4',
            'delivery_method' => $delivery,
            'payment_method' => 'gcash',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];

        $response = $customer
            ? $this->actingAs($customer)->postJson('/checkout', $payload)
            : $this->postJson('/api/orders', $payload);

        return Order::query()->where('order_number', $response->assertCreated()->json('data.order_number'))->firstOrFail();
    }
}
