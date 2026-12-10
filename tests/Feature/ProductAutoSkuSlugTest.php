<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductAutoSkuSlugTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_create_form_suggests_the_next_sku(): void
    {
        $this->makeProduct(['sku' => 'TS-100012']);
        $this->makeProduct(['sku' => 'TS-100020'])->delete();
        $this->makeProduct(['sku' => 'OTHER-999999']);

        $this->assertSame('TS-100021', Product::nextSku());

        $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/create')
            ->assertOk()
            ->assertSee('value="TS-100021"', false)
            ->assertSee('data-auto-slug-source="name"', false);
    }

    public function test_blank_sku_and_slug_are_filled_on_save(): void
    {
        $this->makeProduct(['slug' => 'denim-jacket']);

        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', $this->productData(['sku' => '', 'slug' => '']))
            ->assertSessionHasNoErrors();

        $product = Product::query()->where('name', 'Denim Jacket')->latest('id')->firstOrFail();
        $this->assertStringStartsWith('TS-', $product->sku);
        $this->assertSame('denim-jacket-2', $product->slug);
    }

    public function test_typed_sku_and_slug_are_kept(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', $this->productData(['sku' => 'MY-1', 'slug' => 'My Custom Slug']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['sku' => 'MY-1', 'slug' => 'my-custom-slug']);
    }

    public function test_editing_keeps_sku_and_slug_when_left_blank(): void
    {
        $product = $this->makeProduct(['sku' => 'TS-100050', 'slug' => 'old-slug', 'name' => 'Old name']);

        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData(['id' => $product->id, 'sku' => '', 'slug' => '', 'name' => 'Old name']))
            ->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame('TS-100050', $product->sku);
        $this->assertSame('old-name', $product->slug);
    }

    private function makeProduct(array $attributes): Product
    {
        $category = Category::query()->firstOrCreate(['slug' => 'apparel'], ['name' => 'Apparel', 'is_active' => true]);

        return Product::query()->create(array_merge([
            'sku' => 'X-'.uniqid(),
            'name' => 'Existing item',
            'slug' => 'existing-'.uniqid(),
            'price' => 100,
            'stock_quantity' => 1,
            'condition' => 'good',
            'status' => 'published',
            'category_id' => $category->id,
        ], $attributes));
    }

    private function productData(array $overrides = []): array
    {
        $category = Category::query()->firstOrCreate(['slug' => 'apparel'], ['name' => 'Apparel', 'is_active' => true]);

        return array_merge([
            'name' => 'Denim Jacket',
            'price' => 300,
            'compare_at_price' => 900,
            'stock_quantity' => 1,
            'condition' => 'good',
            'status' => 'published',
            'category_id' => $category->id,
            '_save_action' => 'save_and_back',
        ], $overrides);
    }
}
