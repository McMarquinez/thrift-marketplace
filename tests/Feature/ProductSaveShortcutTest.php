<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSaveShortcutTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_forms_offer_the_keyboard_shortcuts(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/create')
            ->assertOk()
            ->assertSee('__saveShortcutReady', false)
            ->assertSee('var creating = true', false);

        $product = Product::query()->create($this->productData(['sku' => 'TS-9', 'slug' => 'x']));
        $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/'.$product->id.'/edit')
            ->assertOk()
            ->assertSee('var creating = false', false);
    }

    public function test_shift_shortcut_saves_and_opens_a_blank_form_without_changing_the_default(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->withSession(['create.saveAction' => 'save_and_edit'])
            ->post('/admin/product', $this->productData(['_save_action' => 'save_and_edit', '_save_shortcut' => 'new']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(url('/admin/product/create'))
            ->assertSessionHas('create.saveAction', 'save_and_edit');

        $this->assertDatabaseHas('products', ['name' => 'Denim Jacket']);
    }

    public function test_shift_shortcut_leaves_no_remembered_action_when_there_was_none(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', $this->productData(['_save_shortcut' => 'new']))
            ->assertRedirect(url('/admin/product/create'))
            ->assertSessionMissing('create.saveAction');
    }

    public function test_plain_save_still_uses_the_chosen_action(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', $this->productData())
            ->assertRedirect(url('/admin/product'));
    }

    private function productData(array $overrides = []): array
    {
        $category = Category::query()->firstOrCreate(['slug' => 'apparel'], ['name' => 'Apparel', 'is_active' => true]);

        return array_merge([
            'name' => 'Denim Jacket',
            'price' => 300,
            'stock_quantity' => 1,
            'condition' => 'good',
            'status' => 'published',
            'category_id' => $category->id,
            '_save_action' => 'save_and_back',
        ], $overrides);
    }
}
