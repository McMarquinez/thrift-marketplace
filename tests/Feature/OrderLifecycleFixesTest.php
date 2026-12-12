<?php

namespace Tests\Feature;

use App\Mail\OrderExpiredMail;
use App\Models\Category;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use App\Services\LoyaltyService;
use App\Support\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Shipments in Process orders, customer cancellation, closing unpaid orders
 * after the payment window, and fractional rewards points.
 */
class OrderLifecycleFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    /* ---------------------------- Shipments ---------------------------- */

    public function test_delivery_orders_get_a_shipment_that_follows_their_steps(): void
    {
        $order = $this->placeOrder($this->product(), 'shipping');

        $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => 'pending_payment']);
        $this->assertNull($order->fresh()->shipment, 'no shipment while only paid');

        $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => 'paid']);
        $shipment = $order->fresh()->shipment;
        $this->assertNotNull($shipment);
        $this->assertSame(Shipment::STATUS_PROCESSING, $shipment->status);
        $this->assertSame((float) $order->shipping_fee, (float) $shipment->shipping_fee);

        $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => 'packed']);
        $this->assertSame(Shipment::STATUS_SHIPPED, $shipment->fresh()->status);
        $this->assertNotNull($shipment->fresh()->shipped_at);
    }

    public function test_pickup_orders_get_no_shipment(): void
    {
        $order = $this->placeOrder($this->product(), 'pickup');

        foreach (['pending_payment', 'paid', 'packed'] as $from) {
            $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => $from]);
        }

        $this->assertSame(Order::STATUS_SHIPPED, $order->fresh()->status);
        $this->assertSame(0, Shipment::query()->count());

        $this->asAdmin()->post("/admin/order/{$order->id}/shipment", ['courier' => 'LBC'])->assertRedirect();
        $this->assertSame(0, Shipment::query()->count());
    }

    public function test_admin_adds_tracking_and_marks_shipped_in_one_step(): void
    {
        $order = $this->placeOrder($this->product(), 'shipping');
        $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => 'pending_payment']);
        $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => 'paid']);

        $this->asAdmin()->get('/admin/process-orders?stage=send')
            ->assertOk()
            ->assertSee('shipmentModal', false)
            ->assertSee('Mark shipped');

        $this->asAdmin()->post("/admin/order/{$order->id}/shipment", [
            'courier' => ' J&T Express ',
            'tracking_number' => 'JT123456789',
            'shipping_fee' => '95',
            'advance' => '1',
            'from' => 'packed',
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::STATUS_SHIPPED, $order->status);
        $this->assertSame('J&T Express', $order->shipment->courier);
        $this->assertSame('JT123456789', $order->shipment->tracking_number);
        $this->assertSame(95.0, (float) $order->shipment->shipping_fee);
        $this->assertSame(Shipment::STATUS_SHIPPED, $order->shipment->status);

        // Customers see the tracking number when they track the order.
        $this->postJson('/api/orders/track', ['order_number' => $order->order_number, 'email' => 'nina@example.com'])
            ->assertOk()
            ->assertJsonPath('data.shipment.courier', 'J&T Express')
            ->assertJsonPath('data.shipment.tracking_number', 'JT123456789');

        $this->asAdmin()->get('/admin/process-orders?stage=out')->assertOk()->assertSee('JT123456789');
    }

    public function test_saving_tracking_only_does_not_move_the_order(): void
    {
        $order = $this->placeOrder($this->product(), 'local_delivery');
        $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => 'pending_payment']);

        $this->asAdmin()->post("/admin/order/{$order->id}/shipment", ['courier' => 'Our rider'])->assertRedirect();

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertSame('Our rider', $order->fresh()->shipment->courier);
        $this->assertSame(Shipment::STATUS_PENDING, $order->fresh()->shipment->status);
    }

    /* ------------------------ Customer cancellation ------------------------ */

    public function test_customer_cancels_an_unpaid_order_with_a_reason(): void
    {
        $nina = User::factory()->create();
        $product = $this->product(['stock_quantity' => 1]);
        $order = $this->placeOrder($product, 'local_delivery', $nina);

        $this->actingAs($nina)->get('/account/orders')->assertOk()->assertSee('Cancel order')->assertSee('Why are you cancelling?');

        $this->actingAs($nina)
            ->post("/account/orders/{$order->order_number}/cancel", ['reason' => 'changed_mind', 'details' => 'Found one closer to home'])
            ->assertRedirect('/account/orders')
            ->assertSessionHas('order_notice');

        $order->refresh();
        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertSame(Order::CANCELLED_BY_CUSTOMER, $order->cancelled_by);
        $this->assertSame('I changed my mind — Found one closer to home', $order->cancel_reason);
        $this->assertNotNull($order->cancelled_at);

        // The item is free for someone else again.
        $this->assertSame(1, app(\App\Services\InventoryService::class)->getAvailableQuantity($product->fresh()));

        $this->actingAs($nina)->get('/account/orders')
            ->assertSee('You cancelled this order: I changed my mind — Found one closer to home.')
            ->assertDontSee('Why are you cancelling?');

        $this->assertSame('Customer: I changed my mind — Found one closer to home', $order->closedReasonForAdmin());
    }

    public function test_cancel_needs_a_reason_and_details_for_other(): void
    {
        $nina = User::factory()->create();
        $order = $this->placeOrder($this->product(), 'local_delivery', $nina);

        $this->actingAs($nina)->post("/account/orders/{$order->order_number}/cancel", [])
            ->assertSessionHasErrors('reason');
        $this->actingAs($nina)->post("/account/orders/{$order->order_number}/cancel", ['reason' => 'other'])
            ->assertSessionHasErrors('details');

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
    }

    public function test_customer_cancels_a_cash_order_before_packing_and_stock_returns(): void
    {
        $nina = User::factory()->create();
        $product = $this->product(['stock_quantity' => 2]);
        $order = $this->placeOrder($product, 'local_delivery', $nina, ['payment_method' => 'cod']);
        $this->assertSame(1, $product->fresh()->stock_quantity);

        $this->actingAs($nina)
            ->post("/account/orders/{$order->order_number}/cancel", ['reason' => 'ordered_by_mistake'])
            ->assertSessionHas('order_notice');

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(2, $product->fresh()->stock_quantity);
    }

    public function test_customer_cannot_cancel_once_paid_proof_sent_or_packed(): void
    {
        $nina = User::factory()->create();

        $proofSent = $this->placeOrder($this->product(), 'local_delivery', $nina);
        $proofSent->payments()->first()->update(['proof_submitted_at' => now()]);

        $paid = $this->placeOrder($this->product(), 'local_delivery', $nina);
        $this->asAdmin()->post("/admin/order/{$paid->id}/advance", ['from' => 'pending_payment']);

        $packed = $this->placeOrder($this->product(), 'local_delivery', $nina, ['payment_method' => 'cod']);
        $this->asAdmin()->post("/admin/order/{$packed->id}/advance", ['from' => 'processing']);
        $this->assertSame(Order::STATUS_PACKED, $packed->fresh()->status);

        foreach ([$proofSent, $paid, $packed] as $order) {
            $this->actingAs($nina)
                ->post("/account/orders/{$order->order_number}/cancel", ['reason' => 'changed_mind'])
                ->assertSessionHas('order_error');
            $this->assertNotSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        }
    }

    public function test_customer_cannot_cancel_someone_elses_order(): void
    {
        $order = $this->placeOrder($this->product(), 'local_delivery', User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->post("/account/orders/{$order->order_number}/cancel", ['reason' => 'changed_mind'])
            ->assertNotFound();
    }

    /* ---------------------- Payment window passed ---------------------- */

    public function test_unpaid_order_closes_when_its_window_passes_and_the_customer_is_told(): void
    {
        Mail::fake();
        $nina = User::factory()->create();
        $product = $this->product(['stock_quantity' => 1]);
        $order = $this->placeOrder($product, 'local_delivery', $nina);

        $this->travel(31)->minutes();

        // No scheduler needed: opening My orders closes it.
        $this->actingAs($nina)->get('/account/orders')
            ->assertOk()
            ->assertSee('Closed · not paid')
            ->assertSee("Closed because we didn't receive payment")
            ->assertDontSee('Pay &amp; upload proof', false)
            ->assertDontSee('Why are you cancelling?');

        $order->refresh();
        $this->assertSame(Order::STATUS_EXPIRED, $order->status);
        $this->assertSame(Order::CANCELLED_BY_SYSTEM, $order->cancelled_by);
        $this->assertSame('Payment window passed', $order->cancel_reason);
        $this->assertSame(1, app(\App\Services\InventoryService::class)->getAvailableQuantity($product->fresh()));

        Mail::assertQueued(OrderExpiredMail::class, fn (OrderExpiredMail $mail) => $mail->hasTo($nina->email) && $mail->order->is($order));
        Mail::assertQueuedCount(1);

        $this->actingAs($nina)->get('/order-confirmation?order_number='.$order->order_number)
            ->assertOk()
            ->assertSee('This order was closed')
            ->assertSee('Contact us')
            ->assertDontSee('Submit payment proof');

        $this->actingAs($nina)
            ->post("/orders/{$order->order_number}/payment-proof", [])
            ->assertSessionHas('proof_error');
    }

    public function test_order_with_proof_sent_is_not_closed(): void
    {
        Mail::fake();
        $nina = User::factory()->create();
        $order = $this->placeOrder($this->product(), 'local_delivery', $nina);
        // Sending proof stops the clock while the shop checks it.
        $order->update(['expires_at' => null]);
        $order->payments()->first()->update(['proof_submitted_at' => now()]);

        $this->travel(2)->hours();
        $this->artisan('orders:expire-pending')->assertSuccessful();

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        Mail::assertNothingQueued();
    }

    public function test_scheduler_command_closes_overdue_orders_once(): void
    {
        Mail::fake();
        $this->placeOrder($this->product(), 'local_delivery', User::factory()->create());
        $this->travel(31)->minutes();

        $this->artisan('orders:expire-pending')->expectsOutput('Expired 1 pending order(s).');
        $this->artisan('orders:expire-pending')->expectsOutput('Expired 0 pending order(s).');

        Mail::assertQueuedCount(1);
        $this->asAdmin()->get('/admin/order')->assertOk();
    }

    /* --------------------------- Rewards points --------------------------- */

    public function test_default_rate_earns_fractional_points(): void
    {
        $this->assertSame(1.0, Store::loyaltyPointsPer100());

        $nina = User::factory()->create();
        $order = $this->placeOrder($this->product(['price' => 150]), 'local_delivery', $nina);
        $this->asAdmin()->post("/admin/order/{$order->id}/advance", ['from' => 'pending_payment']);

        $this->assertSame(1.5, $nina->loyaltyBalance());
        $this->assertSame(1.5, $order->fresh()->points_earned);
        $this->assertSame(1.5, (float) LoyaltyTransaction::query()->where('type', 'earn')->value('points'));

        // Hundredths are kept, never rounded up: ₱1,234.56 -> 12.34 points.
        $this->assertSame(12.34, app(LoyaltyService::class)->pointsFor(1234.56));
        $this->assertSame(0.99, app(LoyaltyService::class)->pointsFor(99.99));

        $this->actingAs($nina)->get('/rewards')->assertOk()->assertSee('1.5 <span>pts', false)->assertSee('+1.5');
    }

    public function test_fractional_points_can_be_spent_and_are_returned_on_cancel(): void
    {
        $nina = User::factory()->create();
        LoyaltyTransaction::query()->create(['user_id' => $nina->id, 'type' => 'adjust', 'points' => 2.5, 'note' => 'Welcome']);

        $order = $this->placeOrder($this->product(['price' => 300]), 'local_delivery', $nina, ['redeem_points' => 2.5]);
        $this->assertSame(2.5, $order->points_redeemed);
        $this->assertSame(2.5, (float) $order->points_discount);
        $this->assertSame(297.5, (float) $order->total);
        $this->assertSame(0.0, $nina->loyaltyBalance());

        $this->actingAs($nina)->post("/account/orders/{$order->order_number}/cancel", ['reason' => 'changed_mind']);

        $this->assertSame(2.5, $nina->loyaltyBalance());
    }

    public function test_admin_can_adjust_by_fractional_points(): void
    {
        $nina = User::factory()->create();

        $this->asAdmin()->post('/admin/loyalty-transaction', [
            'user_id' => $nina->id,
            'points' => '0.5',
            'note' => 'Rounding fix',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0.5, $nina->loyaltyBalance());
        $this->assertSame('1,234.25', Store::points(1234.25));
        $this->assertSame('12', Store::points(12.0));
    }

    /* ------------------------------ Helpers ------------------------------ */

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

    private function placeOrder(Product $product, string $delivery, ?User $customer = null, array $overrides = []): Order
    {
        $payload = array_merge([
            'customer_name' => 'Neighbor Nina',
            'customer_email' => $customer?->email ?? 'nina@example.com',
            'customer_phone' => '09170000000',
            'shipping_address' => 'Blk 2 Lot 4',
            'delivery_method' => $delivery,
            'payment_method' => 'gcash',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $overrides);

        $response = $customer
            ? $this->actingAs($customer)->postJson('/checkout', $payload)
            : $this->postJson('/api/orders', $payload);

        $response->assertCreated();

        return Order::query()->where('order_number', $response->json('data.order_number'))->firstOrFail();
    }
}
