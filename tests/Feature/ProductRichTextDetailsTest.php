<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductSpreadsheet;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductRichTextDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_cleaner_keeps_formatting_and_strips_anything_unsafe(): void
    {
        $html = RichText::clean(
            '<h1 style="color:red">Title</h1><p class="x" onclick="alert(1)">Hi <b>bold</b> <i>it</i></p>'
            .'<script>alert(1)</script><ul><li>One</li></ul>'
            .'<a href="javascript:alert(1)">bad</a> <a href="https://example.com">good</a><img src=x onerror=alert(1)>'
            .'<p><br></p>'
        );

        $this->assertSame(
            '<h3>Title</h3><p>Hi <strong>bold</strong> <em>it</em></p><ul><li>One</li></ul>'
            .'bad <a href="https://example.com" target="_blank" rel="noopener nofollow ugc">good</a>',
            $html,
        );
        $this->assertSame('', RichText::clean('<p><br></p>'));
    }

    public function test_plain_text_descriptions_still_show_as_paragraphs(): void
    {
        $this->assertSame("<p>Line one<br>\nline two</p>".'<p>Tom &amp; Jerry &lt;3</p>', RichText::toHtml("Line one\nline two\n\nTom & Jerry <3"));
        $this->assertSame('Big sale. Two items', RichText::toPlain('<h3>Big sale.</h3><ul><li>Two items</li></ul>'));
    }

    public function test_form_shows_editor_and_quick_add_chips(): void
    {
        $this->makeProduct(['details' => [['name' => 'Fit', 'value' => 'Relaxed']]]);
        $this->makeProduct(['details' => [['name' => 'Fit', 'value' => 'Slim'], ['name' => 'Color', 'value' => 'Teal']]]);

        $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/create')
            ->assertOk()
            ->assertSee('data-rich-text', false)
            ->assertSee('data-add="Color"', false)
            ->assertSee('data-add="Size"', false)
            // A name used on two products becomes a chip, with its values as picks.
            ->assertSee('data-add="Fit"', false)
            ->assertSee('Teal', false);
    }

    public function test_saving_cleans_description_and_details(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', $this->productData([
                'description' => '<p>Great <b>jacket</b></p><script>x()</script>',
                'details_shown' => '1',
                'details' => [
                    ['name' => ' Color ', 'value' => 'Blue'],
                    ['name' => 'Size', 'value' => ''], // untouched quick-add row
                    ['name' => 'Size', 'value' => 'M'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $product = Product::query()->where('name', 'Denim Jacket')->firstOrFail();
        $this->assertSame('<p>Great <strong>jacket</strong></p>', $product->description);
        $this->assertSame([['name' => 'Color', 'value' => 'Blue'], ['name' => 'Size', 'value' => 'M']], $product->details);
    }

    public function test_removing_every_detail_clears_them(): void
    {
        $product = $this->makeProduct(['details' => [['name' => 'Color', 'value' => 'Red']]]);

        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData([
                'id' => $product->id,
                'sku' => $product->sku,
                'details_shown' => '1',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertNull($product->refresh()->details);
    }

    public function test_shop_page_and_api_show_details_and_formatted_description(): void
    {
        $product = $this->makeProduct([
            'slug' => 'blue-jacket',
            'description' => '<p>Soft <strong>denim</strong></p><ul><li>Two pockets</li></ul>',
            'details' => [['name' => 'Color', 'value' => 'Blue'], ['name' => 'Size', 'value' => 'M']],
        ]);

        $this->get(route('storefront.product', $product))
            ->assertOk()
            ->assertSee('<span class="detail-chip-name">Color</span> Blue', false)
            ->assertSee('<p>Soft <strong>denim</strong></p><ul><li>Two pockets</li></ul>', false)
            ->assertSee('Free delivery nearby. Soft denim Two pockets', false);

        $this->getJson('/api/products/blue-jacket')
            ->assertOk()
            ->assertJsonPath('data.details.1.value', 'M')
            ->assertJsonPath('data.description_html', '<p>Soft <strong>denim</strong></p><ul><li>Two pockets</li></ul>');
    }

    public function test_spreadsheet_exports_and_imports_details(): void
    {
        $product = $this->makeProduct(['sku' => 'TS-1', 'details' => [['name' => 'Color', 'value' => 'Red']]]);
        $sheet = app(ProductSpreadsheet::class);

        $out = fopen('php://memory', 'w+');
        $sheet->export($out);
        rewind($out);
        $this->assertStringContainsString('Color: Red', stream_get_contents($out));

        $csv = "sku,details\nTS-1,Color: Red; Size: L\n";
        $this->assertSame(1, $sheet->plan($csv, false)['counts']['update']);
        $sheet->apply($csv, false);
        $this->assertSame([['name' => 'Color', 'value' => 'Red'], ['name' => 'Size', 'value' => 'L']], $product->refresh()->details);

        // Same details again: nothing to change.
        $this->assertSame(1, $sheet->plan($csv, false)['counts']['unchanged']);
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
