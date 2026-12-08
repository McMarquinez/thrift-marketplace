<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductPageShareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_product_page_has_link_preview_tags_with_price_and_share_image(): void
    {
        $product = $this->makeProduct(['name' => 'Vitamin C Serum', 'slug' => 'vitamin-c-serum', 'price' => 259, 'compare_at_price' => 995]);
        $this->addPhoto($product, 1600, 1200);

        $response = $this->get('/p/vitamin-c-serum')->assertOk();

        $response->assertSee('<meta property="og:title" content="Vitamin C Serum · ₱259 (73% off retail)">', false);
        $response->assertSee('<meta property="og:type" content="product">', false);
        $response->assertSee('<meta property="og:url" content="http://localhost/p/vitamin-c-serum">', false);
        $response->assertSee('Retail ₱995 → ours ₱259.', false);
        $response->assertSee('<meta property="product:price:amount" content="259.00">', false);
        $response->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
        $response->assertSee('"@type":"Product"', false);

        // og:image is an absolute URL to a 1200x630 JPEG on the public disk
        preg_match('/<meta property="og:image" content="([^"]+)"/', $response->getContent(), $m);
        $this->assertStringStartsWith('http://localhost/storage/share/'.$product->id.'-', $m[1]);
        $path = substr(parse_url($m[1], PHP_URL_PATH), strlen('/storage/'));
        Storage::disk('public')->assertExists($path);
        $info = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([1200, 630, 'image/jpeg'], [$info[0], $info[1], $info['mime']]);
    }

    public function test_share_image_is_rebuilt_when_the_cover_changes(): void
    {
        $product = $this->makeProduct(['slug' => 'cover-swap']);
        $first = $this->addPhoto($product, 800, 800);

        $this->get('/p/cover-swap')->assertOk();
        $before = Storage::disk('public')->files('share');
        $this->assertCount(1, $before);

        $first->update(['is_primary' => false]);
        $this->addPhoto($product, 600, 900, primary: true);

        $this->get('/p/cover-swap')->assertOk();
        $after = Storage::disk('public')->files('share');
        $this->assertCount(1, $after);
        $this->assertNotSame($before, $after);
    }

    public function test_product_without_photos_falls_back_to_the_brand_image(): void
    {
        $this->makeProduct(['slug' => 'no-photo']);

        $this->get('/p/no-photo')
            ->assertOk()
            ->assertSee('<meta property="og:image" content="http://localhost/brand/findora-avatar.png">', false)
            ->assertSee('<meta name="twitter:card" content="summary">', false);
    }

    public function test_unpublished_and_unknown_products_are_not_found(): void
    {
        $this->makeProduct(['slug' => 'draft-item', 'status' => Product::STATUS_DRAFT]);

        $this->get('/p/draft-item')->assertNotFound();
        $this->get('/p/does-not-exist')->assertNotFound();
    }

    public function test_product_page_shows_details_cart_button_and_share_buttons(): void
    {
        $this->makeProduct(['name' => 'Ceramic Pan', 'slug' => 'ceramic-pan', 'stock_quantity' => 2]);

        $this->get('/p/ceramic-pan')
            ->assertOk()
            ->assertSee('Ceramic Pan')
            ->assertSee('Only 2 left')
            ->assertSee('data-add-to-cart', false)
            ->assertSee('Copy link')
            ->assertSee('facebook.com/sharer/sharer.php?u='.urlencode('http://localhost/p/ceramic-pan'), false);
    }

    public function test_home_page_has_default_preview_tags(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<meta property="og:site_name" content="Findora">', false)
            ->assertSee('<meta property="og:image" content="http://localhost/brand/findora-avatar.png">', false);
    }

    private function addPhoto(Product $product, int $w, int $h, bool $primary = true): ProductImage
    {
        $path = 'products/'.$product->id.'/'.uniqid().'.jpg';
        Storage::disk('public')->put($path, UploadedFile::fake()->image('p.jpg', $w, $h)->getContent());

        return $product->images()->create([
            'path' => $path,
            'is_primary' => $primary,
            'sort_order' => $product->images()->count() + 1,
        ]);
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
}
