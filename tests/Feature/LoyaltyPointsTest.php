<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Setting;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoyaltyPointsTest extends TestCase
{
    use RefreshDatabase;

    // These tests use 5 points per PHP 100 (the shop default is 1; see
    // test_default_rate_earns_fractional_points), 1 point = PHP 1, and points
    // cover up to 50% of items.
    protected function setUp(): void
    {
        parent::setUp();

        config(['store.loyalty.points_per_100' => 5]);
    }

    public function test_paid_order_earns_points_once(): void
    {
        $user = User::factory()->create();
        $this->checkout($user, $this->product(['price' => 1000]))->assertCreated();
        $order = Order::query()->firstOrFail();

        $this->assertSame(0.0, $user->loyaltyBalance(), 'nothing until paid');

        $this->markPaid($order);
        $this->markPaid($order);
        $order->update(['status' => Order::STATUS_COMPLETED]);

        $this->assertSame(50.0, $user->loyaltyBalance());
        $this->assertSame(50.0, $order->fresh()->points_earned);
        $this->assertSame(1, LoyaltyTransaction::query()->where('type', 'earn')->count());
    }

    public function test_points_earned_exclude_shipping_and_discounts(): void
    {
        Setting::query()->create(['key' => 'shipping_fee', 'value' => '120', 'type' => 'integer']);
        Promotion::query()->create(['name' => 'Sale', 'code' => null, 'type' => 'fixed', 'value' => 200, 'is_active' => true]);
        $user = User::factory()->create();

        $this->checkout($user, $this->product(['price' => 1000]), ['delivery_method' => 'shipping'])->assertCreated();
        $this->markPaid(Order::query()->firstOrFail());

        // Paid 800 for items -> 40 points.
        $this->assertSame(40.0, $user->loyaltyBalance());
    }

    public function test_points_pay_part_of_the_order_up_to_the_cap(): void
    {
        $user = User::factory()->create();
        $this->give($user, 1000);

        $this->checkout($user, $this->product(['price' => 600]), ['redeem_points' => 1000])
            ->assertCreated()
            ->assertJsonPath('data.pricing.points_redeemed', 300)
            ->assertJsonPath('data.pricing.points_discount', 300)
            ->assertJsonPath('data.pricing.total', 300);

        $order = Order::query()->firstOrFail();
        $this->assertSame(300.0, (float) $order->payments()->first()->amount);
        $this->assertSame(700.0, $user->loyaltyBalance());

        // Earns only on what was paid in cash: 300 -> 15 points.
        $this->markPaid($order);
        $this->assertSame(715.0, $user->loyaltyBalance());
    }

    public function test_cannot_spend_more_points_than_the_balance(): void
    {
        $user = User::factory()->create();
        $this->give($user, 40);

        $this->checkout($user, $this->product(['price' => 1000]), ['redeem_points' => 500])
            ->assertCreated()
            ->assertJsonPath('data.pricing.points_redeemed', 40)
            ->assertJsonPath('data.pricing.total', 960);

        $this->assertSame(0.0, $user->loyaltyBalance());
    }

    public function test_cancelled_or_expired_orders_return_spent_points(): void
    {
        $user = User::factory()->create();
        $this->give($user, 100);
        $product = $this->product(['price' => 1000, 'stock_quantity' => 5]);

        $this->checkout($user, $product, ['redeem_points' => 100])->assertCreated();
        $this->assertSame(0.0, $user->loyaltyBalance());

        Order::query()->firstOrFail()->update(['status' => Order::STATUS_CANCELLED]);
        $this->assertSame(100.0, $user->loyaltyBalance());

        $this->checkout($user, $product, ['redeem_points' => 100])->assertCreated();
        Order::query()->latest('id')->firstOrFail()->update(['expires_at' => now()->subMinute()]);
        app(InventoryService::class)->expirePendingOrders();

        $this->assertSame(100.0, $user->loyaltyBalance());
    }

    public function test_cancelling_a_paid_order_takes_back_earned_points(): void
    {
        $user = User::factory()->create();
        $this->checkout($user, $this->product(['price' => 1000]))->assertCreated();
        $order = Order::query()->firstOrFail();
        $this->markPaid($order);
        $this->assertSame(50.0, $user->loyaltyBalance());

        $order->fresh()->update(['status' => Order::STATUS_CANCELLED]);

        $this->assertSame(0.0, $user->loyaltyBalance());
    }

    public function test_admin_cancelling_a_paid_order_takes_back_its_earned_points(): void
    {
        $user = User::factory()->create();
        $this->checkout($user, $this->product(['price' => 200]))->assertCreated();
        $order = Order::query()->firstOrFail();
        $this->markPaid($order);
        $this->assertSame(10.0, $user->loyaltyBalance());

        // Cancel from Admin -> Orders -> Edit, the way the shop does it.
        $order->refresh();
        $form = $order->only([
            'order_number', 'customer_id', 'subtotal', 'shipping_fee', 'discount_amount', 'total',
            'payment_status', 'shipping_status', 'customer_name', 'customer_email', 'customer_phone',
            'shipping_address', 'notes',
        ]);
        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->put('/admin/order/'.$order->id, array_merge($form, ['id' => $order->id, 'status' => Order::STATUS_CANCELLED]))
            ->assertRedirect();

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(0.0, $user->loyaltyBalance());
        $this->assertDatabaseHas('loyalty_transactions', ['order_id' => $order->id, 'type' => 'reverse', 'points' => -10]);
    }

    public function test_earned_points_are_taken_back_in_full_even_if_already_spent(): void
    {
        $user = User::factory()->create();
        $product = $this->product(['price' => 1000, 'stock_quantity' => 5]);

        $this->checkout($user, $product)->assertCreated();
        $first = Order::query()->firstOrFail();
        $this->markPaid($first);
        $this->assertSame(50.0, $user->loyaltyBalance());

        // Spend all 50 on a second order, then cancel the first one.
        $this->checkout($user, $product, ['redeem_points' => 50])->assertJsonPath('data.pricing.points_redeemed', 50);
        $first->fresh()->update(['status' => Order::STATUS_CANCELLED]);

        $this->assertSame(-50.0, $user->loyaltyBalance());

        // Nothing to spend while below zero; the next points fill the gap first.
        $this->actingAs($user)->postJson('/checkout/quote', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertJsonPath('data.loyalty.max_redeemable', 0);
        $this->actingAs($user)->get('/rewards')->assertOk()->assertSee('Your next points fill this in first');
    }

    public function test_refunded_payment_takes_back_earned_points(): void
    {
        $user = User::factory()->create();
        $this->checkout($user, $this->product(['price' => 1000]))->assertCreated();
        $order = Order::query()->firstOrFail();
        $this->markPaid($order);

        $order->fresh()->update(['payment_status' => 'refunded']);

        $this->assertSame(0.0, $user->loyaltyBalance());
    }

    public function test_deleting_an_order_returns_spent_and_takes_back_earned_points(): void
    {
        $user = User::factory()->create();
        $this->give($user, 100);
        $this->checkout($user, $this->product(['price' => 1000]), ['redeem_points' => 100])->assertCreated();
        $order = Order::query()->firstOrFail();
        $this->markPaid($order); // paid 900 -> 45 points
        $this->assertSame(45.0, $user->loyaltyBalance());

        $order->fresh()->delete();

        $this->assertSame(100.0, $user->loyaltyBalance());
    }

    public function test_admin_can_give_points_to_a_customer_below_zero(): void
    {
        $customer = User::factory()->create();
        $this->give($customer, -30);

        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())->post('/admin/loyalty-transaction', [
            'user_id' => $customer->id,
            'points' => 10,
            'note' => 'Goodwill',
        ])->assertSessionHasNoErrors();

        $this->assertSame(-20.0, $customer->loyaltyBalance());
    }

    public function test_guests_cannot_place_orders_or_spend_points(): void
    {
        $product = $this->product(['price' => 1000]);

        $this->postJson('/api/orders', $this->payload($product, ['redeem_points' => 100]))->assertNotFound();
        $this->postJson('/checkout', $this->payload($product, ['redeem_points' => 100]))->assertUnauthorized();

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, LoyaltyTransaction::query()->count());
    }

    public function test_quote_shows_balance_redeemable_and_points_to_earn(): void
    {
        $user = User::factory()->create();
        $this->give($user, 1000);
        $product = $this->product(['price' => 600]);

        $this->actingAs($user)->postJson('/checkout/quote', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertOk()
            ->assertJsonPath('data.loyalty.balance', 1000)
            ->assertJsonPath('data.loyalty.max_redeemable', 300)
            ->assertJsonPath('data.loyalty.points_to_earn', 30)
            ->assertJsonPath('data.points_discount', 0)
            ->assertJsonPath('data.total', 600);

        $this->actingAs($user)->postJson('/checkout/quote', [
            'use_points' => true,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertOk()
            ->assertJsonPath('data.points_redeemed', 300)
            ->assertJsonPath('data.points_discount', 300)
            ->assertJsonPath('data.total', 300)
            ->assertJsonPath('data.loyalty.points_to_earn', 15);
    }

    public function test_settings_change_rates_and_can_switch_points_off(): void
    {
        Setting::query()->create(['key' => 'loyalty_points_per_100', 'value' => '10', 'type' => 'integer']);
        Setting::query()->create(['key' => 'loyalty_point_value', 'value' => '0.5', 'type' => 'string']);
        $user = User::factory()->create();
        $this->give($user, 100);

        $this->checkout($user, $this->product(['price' => 1000]), ['redeem_points' => 100])
            ->assertCreated()
            ->assertJsonPath('data.pricing.points_discount', 50);
        $this->markPaid(Order::query()->firstOrFail());
        $this->assertSame(95.0, $user->loyaltyBalance()); // paid 950 -> 95 points

        Setting::query()->create(['key' => 'loyalty_enabled', 'value' => '0', 'type' => 'boolean']);
        \App\Support\Store::flush();

        $this->actingAs($user)->postJson('/checkout/quote', ['items' => []])
            ->assertOk()
            ->assertJsonPath('data.loyalty', null);
    }

    public function test_rewards_page_shows_balance_and_history(): void
    {
        $user = User::factory()->create();
        $this->give($user, 120, 'Welcome gift');

        $this->actingAs($user)->get('/rewards')
            ->assertOk()
            ->assertSee('120')
            ->assertSee('Welcome gift')
            ->assertSee('Worth ₱120');

        $this->get('/')->assertSee('120 pts');
    }

    public function test_rewards_page_needs_login(): void
    {
        $this->get('/rewards')->assertRedirect('/login');
    }

    public function test_admin_sees_points_history(): void
    {
        $this->give(User::factory()->create(), 10);

        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->get('/admin/loyalty-transaction')
            ->assertOk();
    }

    public function test_admin_can_adjust_points_but_not_below_zero(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, backpack_guard_name())->post('/admin/loyalty-transaction', [
            'user_id' => $customer->id,
            'points' => 75,
            'note' => 'Thanks for your review',
        ])->assertRedirect();

        $this->assertSame(75.0, $customer->loyaltyBalance());
        $this->assertDatabaseHas('loyalty_transactions', ['user_id' => $customer->id, 'type' => 'adjust', 'points' => 75]);

        $this->actingAs($admin, backpack_guard_name())->post('/admin/loyalty-transaction', [
            'user_id' => $customer->id,
            'points' => -100,
            'note' => 'Oops',
        ])->assertSessionHasErrors('points');

        $this->assertSame(75.0, $customer->loyaltyBalance());
    }

    private function give(User $user, int $points, string $note = 'Gift'): void
    {
        LoyaltyTransaction::query()->create(['user_id' => $user->id, 'type' => 'adjust', 'points' => $points, 'note' => $note]);
    }

    private function markPaid(Order $order): void
    {
        app(OrderService::class)->applyPaymentUpdate($order, ['status' => 'paid', 'method' => 'gcash']);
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

    private function payload(Product $product, array $overrides = []): array
    {
        return array_merge([
            'customer_name' => 'Neighbor Nina',
            'customer_email' => 'nina@example.com',
            'customer_phone' => '09170000000',
            'shipping_address' => 'Blk 2 Lot 4',
            'delivery_method' => 'local_delivery',
            'payment_method' => 'gcash',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $overrides);
    }

    private function checkout(User $user, Product $product, array $overrides = [])
    {
        return $this->actingAs($user)->postJson('/checkout', $this->payload($product, $overrides));
    }
}
