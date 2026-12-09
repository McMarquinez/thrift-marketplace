<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartAddOnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_ons_exclude_cart_items_drafts_and_sold_out_products(): void
    {
        $inCart = $this->makeProduct(['sku' => 'CART']);
        $this->makeProduct(['sku' => 'OK']);
        $this->makeProduct(['sku' => 'DRAFT', 'status' => Product::STATUS_DRAFT]);
        $this->makeProduct(['sku' => 'OUT', 'stock_quantity' => 0]);

        $held = $this->makeProduct(['sku' => 'HELD', 'stock_quantity' => 1]);
        $this->postJson('/api/orders', $this->orderPayload($held))->assertCreated();

        $skus = $this->addOnSkus("exclude={$inCart->id}");

        $this->assertSame(['OK'], $skus);
    }

    public function test_add_ons_prefer_the_carts_categories_then_biggest_savings(): void
    {
        $beauty = $this->category('beauty');
        $home = $this->category('home');

        $inCart = $this->makeProduct(['sku' => 'CART', 'category_id' => $beauty->id]);
        $this->makeProduct(['sku' => 'HOME-BIG', 'category_id' => $home->id, 'price' => 100, 'compare_at_price' => 1000]);
        $this->makeProduct(['sku' => 'BEAUTY-SMALL', 'category_id' => $beauty->id, 'price' => 200, 'compare_at_price' => 250]);
        $this->makeProduct(['sku' => 'BEAUTY-BIG', 'category_id' => $beauty->id, 'price' => 100, 'compare_at_price' => 500]);

        $this->assertSame(
            ['BEAUTY-BIG', 'BEAUTY-SMALL', 'HOME-BIG'],
            $this->addOnSkus("exclude={$inCart->id}")
        );
    }

    public function test_add_ons_respect_the_price_cap_setting(): void
    {
        $this->makeProduct(['sku' => 'CHEAP', 'price' => 150]);
        $this->makeProduct(['sku' => 'PRICEY', 'price' => 900, 'compare_at_price' => 2000]);

        $this->assertSame(['CHEAP'], $this->addOnSkus(), 'default cap is 500');

        Setting::query()->create(['key' => 'addon_max_price', 'value' => '0', 'type' => 'integer']);
        Store::flush(); // settings are cached for the request

        $this->assertEqualsCanonicalizing(['CHEAP', 'PRICEY'], $this->addOnSkus());
    }

    public function test_add_ons_limit_is_clamped(): void
    {
        foreach (range(1, 10) as $i) {
            $this->makeProduct(['sku' => "S-{$i}"]);
        }

        $this->assertCount(4, $this->addOnSkus());
        $this->assertCount(2, $this->addOnSkus('limit=2'));
        $this->assertCount(8, $this->addOnSkus('limit=50'));
    }

    public function test_add_ons_route_is_not_treated_as_a_product_slug(): void
    {
        $this->getJson('/api/products/add-ons?exclude=abc,,-3')->assertOk()->assertJsonPath('data', []);
    }

    public function test_cart_page_has_the_add_ons_strip(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/cart')
            ->assertOk()
            ->assertSee('id="cartAddOns"', false)
            ->assertSee('Add these too');
    }

    private function addOnSkus(string $query = ''): array
    {
        return collect($this->getJson('/api/products/add-ons?'.$query)->assertOk()->json('data'))->pluck('sku')->all();
    }

    private function category(string $slug): Category
    {
        return Category::query()->firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug), 'is_active' => true]);
    }

    private function makeProduct(array $overrides = []): Product
    {
        return Product::query()->create(array_merge([
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Sample serum',
            'slug' => 'sample-'.uniqid(),
            'price' => 300,
            'compare_at_price' => 1000,
            'stock_quantity' => 3,
            'condition' => 'new',
            'status' => Product::STATUS_PUBLISHED,
            'category_id' => $this->category('beauty')->id,
        ], $overrides));
    }

    private function orderPayload(Product $product): array
    {
        return [
            'customer_name' => 'Neighbor Nina',
            'customer_email' => 'nina@example.com',
            'customer_phone' => '09170000000',
            'shipping_address' => 'Blk 2 Lot 4',
            'payment_method' => 'gcash',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];
    }
}
