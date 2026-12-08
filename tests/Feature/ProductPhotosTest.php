<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductPhotosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->admin = User::factory()->admin()->create();
    }

    public function test_photos_upload_with_the_product_and_first_becomes_cover(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', $this->productData([
                'new_photos' => [
                    UploadedFile::fake()->image('front.jpg', 3000, 2000),
                    UploadedFile::fake()->image('back.png', 800, 800),
                ],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();
        $images = $product->images;

        $this->assertCount(2, $images);
        $this->assertTrue($images[0]->is_primary);
        $this->assertFalse($images[1]->is_primary);

        foreach ($images as $image) {
            $this->assertStringEndsWith('.webp', $image->path);
            Storage::disk('public')->assertExists($image->path);
        }

        // Large phone photos are scaled down to 1600px on the longest side.
        [$width] = getimagesizefromstring(Storage::disk('public')->get($images[0]->path));
        $this->assertSame(1600, $width);

        $this->getJson('/api/products/'.$product->slug)
            ->assertOk()
            ->assertJsonPath('data.primary_image.path', $images[0]->path)
            ->assertJsonCount(2, 'data.images');
    }

    public function test_update_can_change_cover_and_remove_photos(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', $this->productData([
                'new_photos' => [
                    UploadedFile::fake()->image('a.jpg'),
                    UploadedFile::fake()->image('b.jpg'),
                ],
            ]));

        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();
        [$first, $second] = $product->images->all();

        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData([
                'id' => $product->id,
                'cover_photo' => $second->id,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertTrue($second->fresh()->is_primary);
        $this->assertFalse($first->fresh()->is_primary);

        // Removing the cover promotes the remaining photo.
        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData([
                'id' => $product->id,
                'remove_photos' => [$second->id],
            ]))
            ->assertSessionHasNoErrors();

        $this->assertNull($second->fresh());
        Storage::disk('public')->assertMissing($second->path);
        $this->assertTrue($first->fresh()->is_primary);
    }

    public function test_non_image_uploads_are_rejected(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', $this->productData([
                'new_photos' => [UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')],
            ]))
            ->assertSessionHasErrors('new_photos.0');

        $this->assertDatabaseMissing('products', ['sku' => 'PH-1']);
    }

    public function test_admin_product_list_renders_with_thumbnails(): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', $this->productData([
                'new_photos' => [UploadedFile::fake()->image('a.jpg')],
            ]));

        $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/create')
            ->assertOk()
            ->assertSee('Add photos')
            ->assertSee('enctype="multipart/form-data"', false);

        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();
        $this->assertNotNull($product->coverImageUrl());
        $this->assertStringStartsWith('/storage/products/'.$product->id.'/', $product->coverImageUrl());
    }

    private function productData(array $overrides = []): array
    {
        $category = Category::query()->firstOrCreate(['slug' => 'beauty'], ['name' => 'Beauty', 'is_active' => true]);

        return array_merge([
            'sku' => 'PH-1',
            'name' => 'Photo test serum',
            'slug' => 'photo-test-serum',
            'price' => 300,
            'compare_at_price' => 900,
            'stock_quantity' => 2,
            'condition' => 'new',
            'status' => 'published',
            'category_id' => $category->id,
            '_save_action' => 'save_and_back',
        ], $overrides);
    }
}
