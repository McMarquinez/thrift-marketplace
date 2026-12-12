<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductArrangeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_new_products_go_to_the_top_of_the_featured_order(): void
    {
        $a = $this->product('A');
        $b = $this->product('B');
        $c = $this->product('C');

        $this->assertSame([$c->id, $b->id, $a->id], Product::query()->shopOrder()->pluck('id')->all());
        $this->assertSame(['TS-C', 'TS-B', 'TS-A'], $this->featuredSkus());
    }

    public function test_admin_can_save_a_new_order(): void
    {
        $a = $this->product('A');
        $b = $this->product('B');
        $c = $this->product('C');
        $archived = $this->product('X', ['status' => 'archived']);
        $before = $a->fresh()->updated_at;

        $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/arrange')
            ->assertOk()
            ->assertSee('Arrange products')
            ->assertSee('TS-A')
            ->assertDontSee('TS-X');

        $this->travel(1)->hours();
        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product/arrange', ['order' => [$a->id, $c->id, $b->id]])
            ->assertRedirect(route('admin.product.arrange'));

        $this->assertSame([$a->id, $c->id, $b->id, $archived->id], Product::query()->shopOrder()->pluck('id')->all());
        $this->assertSame(['TS-A', 'TS-C', 'TS-B'], $this->featuredSkus());
        // Reordering is not an edit: sold-item visibility goes by updated_at.
        $this->assertEquals($before, $a->fresh()->updated_at);
    }

    public function test_sold_items_still_come_after_available_ones(): void
    {
        $sold = $this->product('S', ['stock_quantity' => 0]);
        $this->product('A');
        Product::arrange([$sold->id]);

        $this->assertSame(['TS-A', 'TS-S'], $this->featuredSkus());
    }

    public function test_form_can_move_a_product_to_the_top_or_bottom(): void
    {
        $a = $this->product('A');
        $b = $this->product('B');

        $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/'.$a->id.'/edit')
            ->assertOk()
            ->assertSee('Place in the shop')
            ->assertSee('Keep where it is');

        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$a->id, $this->formData($a, ['shop_position' => 'top']))
            ->assertRedirect();
        $this->assertSame(['TS-A', 'TS-B'], $this->featuredSkus());

        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$a->id, $this->formData($a, ['shop_position' => '']))
            ->assertRedirect();
        $this->assertSame(['TS-A', 'TS-B'], $this->featuredSkus());

        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$a->id, $this->formData($a, ['shop_position' => 'bottom']))
            ->assertRedirect();
        $this->assertSame(['TS-B', 'TS-A'], $this->featuredSkus());
    }

    public function test_creating_at_the_bottom(): void
    {
        $this->product('A');
        $category = Category::query()->first();

        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', [
                'sku' => 'TS-N', 'name' => 'New thing', 'price' => 100, 'stock_quantity' => 1,
                'condition' => 'good', 'status' => 'published', 'category_id' => $category->id,
                'shop_position' => 'bottom', '_save_action' => 'save_and_back',
            ])
            ->assertRedirect();

        $this->assertSame(['TS-A', 'TS-N'], $this->featuredSkus());
    }

    private function featuredSkus(): array
    {
        return collect($this->getJson('/api/products?sort=featured')->assertOk()->json('data'))->pluck('sku')->all();
    }

    private function formData(Product $product, array $overrides = []): array
    {
        return array_merge([
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'slug' => $product->slug,
            'price' => 300,
            'stock_quantity' => 1,
            'condition' => 'good',
            'status' => 'published',
            'category_id' => $product->category_id,
            '_save_action' => 'save_and_back',
        ], $overrides);
    }

    private function product(string $code, array $overrides = []): Product
    {
        $category = Category::query()->firstOrCreate(['slug' => 'apparel'], ['name' => 'Apparel', 'is_active' => true]);

        return Product::query()->create(array_merge([
            'sku' => 'TS-'.$code,
            'name' => 'Item '.$code,
            'slug' => 'item-'.strtolower($code),
            'price' => 300,
            'stock_quantity' => 1,
            'condition' => 'good',
            'status' => 'published',
            'category_id' => $category->id,
        ], $overrides));
    }
}
