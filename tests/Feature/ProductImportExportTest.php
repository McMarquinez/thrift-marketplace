<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        Category::query()->create(['name' => 'Beauty', 'slug' => 'beauty', 'is_active' => true]);
    }

    public function test_export_lists_products_with_category_and_brand_names(): void
    {
        $brand = Brand::query()->create(['name' => 'Glow Co', 'slug' => 'glow-co', 'is_active' => true]);
        $this->makeProduct(['sku' => 'TS-1', 'name' => 'Serum', 'brand_id' => $brand->id]);
        $this->makeProduct(['sku' => 'TS-2', 'name' => '=HYPERLINK("x")']);

        $csv = $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/export')
            ->assertOk()
            ->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('sku,name,slug,category,brand,condition,status,price,retail_price,cost_price,stock', $csv);
        $this->assertStringContainsString('TS-1,Serum,', $csv);
        $this->assertStringContainsString(',Beauty,"Glow Co",new,published,300.00,1000.00,,2,', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv); // formulas never run
    }

    public function test_exported_file_imports_back_with_no_changes(): void
    {
        $this->makeProduct(['sku' => 'TS-1']);
        $this->makeProduct(['sku' => 'TS-2', 'name' => '-50% sticker set', 'compare_at_price' => null]);

        $csv = $this->actingAs($this->admin, backpack_guard_name())->get('/admin/product/export')->streamedContent();

        $this->upload($csv)->assertRedirect(backpack_url('product/import'));
        $this->get('/admin/product/import')->assertOk()->assertSee('No change')->assertDontSee('Problem</span>', false);
    }

    public function test_preview_shows_new_and_updated_rows_without_saving(): void
    {
        $this->makeProduct(['sku' => 'TS-1', 'price' => 300, 'stock_quantity' => 2]);

        $this->upload(<<<'CSV'
            sku,name,category,price,retail_price,stock,condition
            TS-1,,,250,,5,
            TS-9,Wireless earbuds,beauty,"PHP 1,299.50",2499,,Opened never used
            CSV)->assertRedirect(backpack_url('product/import'));

        $this->get('/admin/product/import')
            ->assertOk()
            ->assertSee('Wireless earbuds')
            ->assertSee('Import 2 products');

        $this->assertSame(1, Product::query()->count());
        $this->assertSame(2, Product::query()->first()->stock_quantity);
    }

    public function test_confirm_creates_and_updates_products(): void
    {
        $this->makeProduct(['sku' => 'TS-1', 'name' => 'Serum', 'price' => 300, 'stock_quantity' => 2, 'short_description' => 'Keep me']);

        $this->upload(<<<'CSV'
            SKU;Name;Category;Our price;Retail price;Stock;Condition;Brand
            TS-1;;;250;;5;;
            TS-9;Wireless earbuds;Beauty;"₱1,299.50";2499;;Opened, never used;Sony
            CSV, createMissing: true);

        $this->post('/admin/product/import/confirm')->assertRedirect(backpack_url('product'));

        $updated = Product::query()->where('sku', 'TS-1')->first();
        $this->assertSame('250.00', $updated->price);
        $this->assertSame(5, $updated->stock_quantity);
        $this->assertSame('Serum', $updated->name); // blank cell keeps it
        $this->assertSame('Keep me', $updated->short_description); // missing column keeps it

        $new = Product::query()->where('sku', 'TS-9')->first();
        $this->assertSame('Wireless earbuds', $new->name);
        $this->assertSame('wireless-earbuds', $new->slug);
        $this->assertSame('1299.50', $new->price);
        $this->assertSame('2499.00', $new->compare_at_price);
        $this->assertSame('like_new', $new->condition);
        $this->assertSame(Product::STATUS_DRAFT, $new->status);
        $this->assertSame(1, $new->stock_quantity);
        $this->assertSame('Sony', $new->brand->name);
        $this->assertSame('Beauty', $new->category->name);

        $this->assertSame([], Storage::disk('local')->files('product-imports'));
    }

    public function test_any_problem_blocks_the_whole_import(): void
    {
        $this->makeProduct(['sku' => 'TS-1', 'slug' => 'taken']);

        $this->upload(<<<'CSV'
            sku,name,slug,category,price,retail_price,stock,condition,status
            TS-2,Good row,,Beauty,100,,1,new,draft
            TS-3,Bad price,,Beauty,abc,,1,new,draft
            TS-4,Cheap retail,,Beauty,500,100,1,new,draft
            TS-5,Unknown cat,,Gadgets,100,,1,new,draft
            TS-6,Bad stock,,Beauty,100,,1.5,new,draft
            TS-7,Bad condition,,Beauty,100,,1,mint,draft
            TS-8,Bad status,,Beauty,100,,1,new,live
            TS-9,Slug clash,taken,Beauty,100,,1,new,draft
            TS-2,Duplicate,,Beauty,100,,1,new,draft
            ,No sku,,Beauty,100,,1,new,draft
            TS-10,,,,,,,,
            CSV);

        $this->get('/admin/product/import')
            ->assertOk()
            ->assertSee('Price &quot;abc&quot; isn&#039;t a valid amount.', false)
            ->assertSee('Retail price should be the same as or higher than our price.')
            ->assertSee('Category &quot;Gadgets&quot; doesn&#039;t exist yet.', false)
            ->assertSee('must be a whole number')
            ->assertSee('Condition &quot;mint&quot;', false)
            ->assertSee('must be draft, published or archived')
            ->assertSee('is already used by another product')
            ->assertSee('Each SKU can appear once.')
            ->assertSee('SKU is missing.')
            ->assertSee('Name is needed for a new product.')
            ->assertSee('Category is needed for a new product.');

        $this->post('/admin/product/import/confirm')->assertRedirect(backpack_url('product/import'));
        $this->assertSame(1, Product::query()->count());
    }

    public function test_file_without_sku_heading_is_rejected(): void
    {
        $this->upload("name,price\nSerum,100\n");

        $this->get('/admin/product/import')->assertSee('with a &quot;sku&quot; column', false);
    }

    public function test_template_downloads(): void
    {
        $csv = $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/import/template')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('sku,name,slug,category', $csv);
        $this->assertStringContainsString('TS-000101', $csv);
    }

    public function test_product_list_has_import_and_export_buttons(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product')
            ->assertOk()
            ->assertSee('/admin/product/import')
            ->assertSee('/admin/product/export');
    }

    public function test_customers_cannot_import_or_export(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer, backpack_guard_name())->get('/admin/product/export')->assertRedirect(backpack_url('login'));
        $this->actingAs($customer, backpack_guard_name())->get('/admin/product/import')->assertRedirect(backpack_url('login'));
        $this->actingAs($customer, backpack_guard_name())->post('/admin/product/import/confirm')->assertRedirect(backpack_url('login'));
    }

    private function upload(string $csv, bool $createMissing = false)
    {
        $file = UploadedFile::fake()->createWithContent('products.csv', $csv);

        return $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product/import', array_filter(['file' => $file, 'create_missing' => $createMissing ? '1' : null]));
    }

    private function makeProduct(array $overrides = []): Product
    {
        return Product::query()->create(array_merge([
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Serum',
            'slug' => 'serum-'.uniqid(),
            'price' => 300,
            'compare_at_price' => 1000,
            'stock_quantity' => 2,
            'condition' => 'new',
            'status' => Product::STATUS_PUBLISHED,
            'category_id' => Category::query()->where('slug', 'beauty')->value('id'),
        ], $overrides));
    }
}
