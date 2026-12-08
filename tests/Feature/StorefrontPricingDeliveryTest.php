<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontPricingDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::query()->create(['key' => 'shipping_fee', 'value' => '120', 'type' => 'integer']);
    }

    public function test_product_api_exposes_retail_price_and_savings(): void
    {
        $this->makeProduct(['sku' => 'S-1', 'price' => 300, 'compare_at_price' => 1000]);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('data.0.price', 300)
            ->assertJsonPath('data.0.retail_price', 1000)
            ->assertJsonPath('data.0.savings_amount', 700)
            ->assertJsonPath('data.0.savings_percent', 70)
            ->assertJsonPath('data.0.condition_label', 'Sealed / brand new');
    }

    public function test_retail_price_is_hidden_when_not_higher_than_our_price(): void
    {
        $this->makeProduct(['sku' => 'S-1', 'price' => 300, 'compare_at_price' => 300]);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('data.0.retail_price', null)
            ->assertJsonPath('data.0.savings_percent', 0);
    }

    public function test_savings_sort_puts_biggest_percentage_first(): void
    {
        $this->makeProduct(['sku' => 'SMALL', 'slug' => 'small', 'price' => 900, 'compare_at_price' => 1000]);
        $this->makeProduct(['sku' => 'BIG', 'slug' => 'big', 'price' => 100, 'compare_at_price' => 1000]);
        $this->makeProduct(['sku' => 'NONE', 'slug' => 'none', 'price' => 100, 'compare_at_price' => null]);

        $skus = collect($this->getJson('/api/products?sort=savings')->json('data'))->pluck('sku')->all();

        $this->assertSame(['BIG', 'SMALL', 'NONE'], $skus);
    }

    public function test_in_stock_filter_excludes_sold_out_and_fully_reserved_products(): void
    {
        $this->makeProduct(['sku' => 'IN', 'stock_quantity' => 2]);
        $this->makeProduct(['sku' => 'OUT', 'stock_quantity' => 0]);
        $reserved = $this->makeProduct(['sku' => 'HELD', 'stock_quantity' => 1]);

        $this->postJson('/api/orders', $this->orderPayload($reserved))->assertCreated();

        $skus = collect($this->getJson('/api/products?available_only=1')->assertOk()->json('data'))->pluck('sku')->all();

        $this->assertSame(['IN'], $skus);
    }

    public function test_local_delivery_is_free(): void
    {
        $product = $this->makeProduct(['price' => 250]);

        $this->postJson('/api/orders', $this->orderPayload($product, ['delivery_method' => 'local_delivery']))
            ->assertCreated()
            ->assertJsonPath('data.delivery_method', 'local_delivery')
            ->assertJsonPath('data.pricing.shipping_fee', 0)
            ->assertJsonPath('data.pricing.total', 250);
    }

    public function test_shipping_outside_area_charges_the_shipping_fee(): void
    {
        $product = $this->makeProduct(['price' => 250]);

        $this->postJson('/api/orders', $this->orderPayload($product, ['delivery_method' => 'shipping']))
            ->assertCreated()
            ->assertJsonPath('data.pricing.shipping_fee', 120)
            ->assertJsonPath('data.pricing.total', 370);
    }

    public function test_pickup_does_not_require_an_address(): void
    {
        $product = $this->makeProduct(['price' => 250]);

        $payload = $this->orderPayload($product, ['delivery_method' => 'pickup']);
        unset($payload['shipping_address']);

        $this->postJson('/api/orders', $payload)
            ->assertCreated()
            ->assertJsonPath('data.delivery_method', 'pickup')
            ->assertJsonPath('data.shipping_address', 'Pickup')
            ->assertJsonPath('data.pricing.total', 250);
    }

    public function test_delivery_requires_an_address_and_a_known_method(): void
    {
        $product = $this->makeProduct();

        $payload = $this->orderPayload($product, ['delivery_method' => 'local_delivery']);
        unset($payload['shipping_address']);
        $this->postJson('/api/orders', $payload)->assertUnprocessable()->assertJsonValidationErrors('shipping_address');

        $this->postJson('/api/orders', $this->orderPayload($product, ['delivery_method' => 'drone']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('delivery_method');
    }

    public function test_storefront_pages_render_with_brand(): void
    {
        $this->get('/')->assertOk()->assertSee(config('store.name'))->assertSee('Free delivery');
        $this->get('/track-order')->assertOk();
        $this->get('/login')->assertOk()->assertSee(config('store.name'));

        $this->actingAs(User::factory()->create())
            ->get('/cart')
            ->assertOk()
            ->assertSee('Free local delivery')
            ->assertSee('₱120.00', false);
    }

    private function makeProduct(array $overrides = []): Product
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'beauty'],
            ['name' => 'Beauty', 'is_active' => true]
        );

        return Product::query()->create(array_merge([
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Sample serum',
            'slug' => 'sample-serum-'.uniqid(),
            'price' => 300,
            'compare_at_price' => 1000,
            'stock_quantity' => 3,
            'condition' => 'new',
            'status' => Product::STATUS_PUBLISHED,
            'category_id' => $category->id,
        ], $overrides));
    }

    private function orderPayload(Product $product, array $overrides = []): array
    {
        return array_merge([
            'customer_name' => 'Neighbor Nina',
            'customer_email' => 'nina@example.com',
            'customer_phone' => '09170000000',
            'shipping_address' => 'Blk 2 Lot 4',
            'payment_method' => 'gcash',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $overrides);
    }
}
