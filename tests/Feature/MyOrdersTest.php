<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Services\LoyaltyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_log_in(): void
    {
        $this->get('/account')->assertRedirect('/login');
        $this->get('/account/orders')->assertRedirect('/login');
    }

    public function test_customer_sees_only_their_own_orders_newest_first(): void
    {
        $nina = User::factory()->create(['email' => 'nina@example.com']);
        $other = User::factory()->create(['email' => 'other@example.com']);
        $product = $this->makeProduct(['stock_quantity' => 5]);

        $first = $this->placeOrder($nina, $product, ['payment_method' => 'cod']);
        $second = $this->placeOrder($nina, $product, ['delivery_method' => 'shipping', 'payment_method' => 'gcash']);
        $theirs = $this->placeOrder($other, $product, ['customer_email' => 'other@example.com']);

        $this->actingAs($nina)
            ->get('/account/orders')
            ->assertOk()
            ->assertSeeInOrder([$second, $first])
            ->assertDontSee($theirs)
            ->assertSee('Preparing')            // cash order, confirmed
            ->assertSee('Waiting for payment')  // GCash order
            ->assertSee('Pay &amp; upload proof', false)
            ->assertSee('Cash on delivery');
    }

    public function test_empty_state(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/account/orders')
            ->assertOk()
            ->assertSee('No orders yet');
    }

    public function test_old_my_orders_link_redirects_into_the_account(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/my-orders')
            ->assertRedirect('/account/orders');
    }

    public function test_account_shows_points_earned_total_saved_and_latest_orders(): void
    {
        $nina = User::factory()->create(['name' => 'Nina Cruz', 'email' => 'nina@example.com']);
        $product = $this->makeProduct(['price' => 1000, 'stock_quantity' => 5]);
        Promotion::query()->create(['name' => 'Sale', 'code' => null, 'type' => 'fixed', 'value' => 200, 'is_active' => true]);

        $paid = $this->placeOrder($nina, $product);
        $pending = $this->placeOrder($nina, $product);
        $paidOrder = Order::query()->where('order_number', $paid)->firstOrFail();
        $paidOrder->update(['status' => Order::STATUS_PAID, 'payment_status' => 'paid']);
        app(LoyaltyService::class)->syncOrder($paidOrder->fresh());

        $this->actingAs($nina)
            ->get('/account')
            ->assertOk()
            ->assertSee('My account')
            ->assertSee('Hi, Nina')
            // ₱800 paid for items at 1 point per ₱100 = 8 points.
            ->assertSeeInOrder(['Points balance', '8 <span>pts', 'Points earned', '8 <span>pts', 'Total saved', '₱200'], false)
            ->assertSeeInOrder([$pending, $paid])
            ->assertSee('nina@example.com');
    }

    public function test_account_empty_state(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/account')
            ->assertOk()
            ->assertSee('No orders yet')
            ->assertSee('Total saved');
    }

    private function placeOrder(User $user, Product $product, array $overrides = []): string
    {
        return $this->actingAs($user)->postJson('/checkout', array_merge([
            'customer_name' => 'Neighbor',
            'customer_email' => $user->email,
            'customer_phone' => '09170000000',
            'delivery_method' => 'local_delivery',
            'shipping_address' => 'Blk 2 Lot 4',
            'payment_method' => 'gcash',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $overrides))->assertCreated()->json('data.order_number');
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
}
