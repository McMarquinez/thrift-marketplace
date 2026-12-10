<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_log_in(): void
    {
        $this->get('/my-orders')->assertRedirect('/login');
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
            ->get('/my-orders')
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
            ->get('/my-orders')
            ->assertOk()
            ->assertSee('No orders yet');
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
