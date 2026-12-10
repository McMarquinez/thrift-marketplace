<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SoldBadgesTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_product_reports_available_reserved_or_sold(): void
    {
        $available = $this->makeProduct(['name' => 'Still here']);
        $reserved = $this->makeProduct(['name' => 'Being paid for', 'stock_quantity' => 1]);
        $this->order($reserved, Order::STATUS_PENDING_PAYMENT, now(), expiresAt: now()->addMinutes(20));
        $sold = $this->makeProduct(['name' => 'Gone', 'stock_quantity' => 0]);
        $this->order($sold, Order::STATUS_PAID, now()->subDay());

        $states = collect($this->getJson('/api/products')->assertOk()->json('data'))
            ->pluck('availability', 'name');

        $this->assertSame('available', $states['Still here']);
        $this->assertSame('reserved', $states['Being paid for']);
        $this->assertSame('sold', $states['Gone']);
    }

    public function test_available_items_come_first_then_reserved_then_sold(): void
    {
        // Created so that "newest first" alone would put sold first.
        $available = $this->makeProduct(['name' => 'A', 'price' => 900]);
        $reserved = $this->makeProduct(['name' => 'R', 'stock_quantity' => 1]);
        $this->order($reserved, Order::STATUS_PENDING_PAYMENT, now(), expiresAt: now()->addMinutes(20));
        $sold = $this->makeProduct(['name' => 'S', 'stock_quantity' => 0, 'price' => 10]);
        $this->order($sold, Order::STATUS_COMPLETED, now()->subDay());

        foreach (['latest', 'price_asc', 'savings'] as $sort) {
            $names = collect($this->getJson('/api/products?sort='.$sort)->json('data'))->pluck('name')->all();
            $this->assertSame(['A', 'R', 'S'], $names, "sort={$sort}");
        }

        $this->getJson('/api/products')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.available_total', 1);
    }

    public function test_an_expired_hold_makes_the_item_available_again(): void
    {
        $product = $this->makeProduct(['stock_quantity' => 1]);
        $this->order($product, Order::STATUS_PENDING_PAYMENT, now()->subHour(), expiresAt: now()->subMinutes(5));

        $this->getJson('/api/products')->assertJsonPath('data.0.availability', 'available');
    }

    public function test_sold_items_leave_the_shop_after_the_visible_days(): void
    {
        $recent = $this->makeProduct(['name' => 'Sold yesterday', 'stock_quantity' => 0]);
        $this->order($recent, Order::STATUS_PAID, now()->subDay());
        $old = $this->makeProduct(['name' => 'Sold last month', 'stock_quantity' => 0]);
        $this->order($old, Order::STATUS_COMPLETED, now()->subDays(30));
        $this->makeProduct(['name' => 'In stock']);

        $names = collect($this->getJson('/api/products')->json('data'))->pluck('name');
        $this->assertTrue($names->contains('Sold yesterday'));
        $this->assertFalse($names->contains('Sold last month'));
        $this->assertTrue($names->contains('In stock'));

        // 0 = keep sold items forever.
        Setting::query()->create(['key' => 'sold_visible_days', 'value' => '0', 'type' => 'integer']);
        Store::flush();
        $this->assertTrue(collect($this->getJson('/api/products')->json('data'))->pluck('name')->contains('Sold last month'));
    }

    public function test_items_set_to_zero_by_hand_use_their_last_edit_date(): void
    {
        $product = $this->makeProduct(['name' => 'Hand zeroed', 'stock_quantity' => 0]);
        $product->forceFill(['updated_at' => now()->subDays(20)])->saveQuietly();

        $this->assertFalse(collect($this->getJson('/api/products')->json('data'))->pluck('name')->contains('Hand zeroed'));
    }

    public function test_in_stock_only_hides_reserved_and_sold(): void
    {
        $this->makeProduct(['name' => 'Here']);
        $this->makeProduct(['name' => 'Gone', 'stock_quantity' => 0]);

        $this->getJson('/api/products?available_only=1')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Here');
    }

    public function test_product_page_shows_the_sold_state(): void
    {
        $product = $this->makeProduct(['stock_quantity' => 0, 'price' => 320, 'compare_at_price' => 520]);

        $this->get('/p/'.$product->slug)
            ->assertOk()
            ->assertSee('badge-sold', false)
            ->assertSee('Scored for')
            ->assertSee('Someone saved ₱200')
            ->assertSee('You missed this one.')
            ->assertSee('Sold. New finds drop every week.', false);
    }

    public function test_product_page_shows_the_reserved_state(): void
    {
        $product = $this->makeProduct(['stock_quantity' => 1]);
        $this->order($product, Order::STATUS_PENDING_PAYMENT, now(), expiresAt: now()->addMinutes(20));

        $this->get('/p/'.$product->slug)
            ->assertOk()
            ->assertSee('badge-reserved', false)
            ->assertSee('Someone is checking out with this.')
            ->assertDontSee('Scored for');
    }

    private function makeProduct(array $overrides = []): Product
    {
        $category = Category::query()->firstOrCreate(['slug' => 'beauty'], ['name' => 'Beauty', 'is_active' => true]);

        return Product::query()->create(array_merge([
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Serum',
            'slug' => 'serum-'.uniqid(),
            'price' => 300,
            'compare_at_price' => 1000,
            'stock_quantity' => 2,
            'condition' => 'new',
            'status' => Product::STATUS_PUBLISHED,
            'category_id' => $category->id,
        ], $overrides));
    }

    private function order(Product $product, string $status, Carbon $at, ?Carbon $expiresAt = null): Order
    {
        $customer = Customer::query()->create(['name' => 'Buyer']);
        $paid = $status !== Order::STATUS_PENDING_PAYMENT;

        $order = Order::query()->create([
            'order_number' => 'TM-'.uniqid(),
            'customer_id' => $customer->id,
            'status' => $status,
            'subtotal' => 300,
            'total' => 300,
            'payment_status' => $paid ? 'paid' : 'pending',
            'customer_name' => 'Buyer',
            'shipping_address' => 'Blk 2 Lot 4',
            'paid_at' => $paid ? $at : null,
            'expires_at' => $expiresAt,
        ]);
        $order->forceFill(['created_at' => $at])->saveQuietly();

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit_price' => 300,
            'quantity' => 1,
            'subtotal' => 300,
        ]);

        return $order;
    }
}
