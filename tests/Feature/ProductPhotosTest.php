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

    public function test_each_photo_gets_a_square_card_and_a_medium_copy(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('wide.jpg', 3000, 2000)]);
        $image = Product::query()->where('sku', 'PH-1')->firstOrFail()->images->first();
        $disk = Storage::disk('public');

        $this->assertSame(['card', 'medium'], array_keys($image->sizes));
        [$cardW, $cardH] = getimagesizefromstring($disk->get($image->sizes['card']));
        [$mediumW, $mediumH] = getimagesizefromstring($disk->get($image->sizes['medium']));

        $this->assertSame([600, 600], [$cardW, $cardH]);
        $this->assertSame([1000, 667], [$mediumW, $mediumH]);

        // Shop cards and the admin list use the small copy; the API offers every size.
        $this->assertStringEndsWith($image->sizes['card'], $image->product->coverImageUrl());
        $this->getJson('/api/products/photo-test-serum')
            ->assertJsonPath('data.primary_image.card_path', $image->sizes['card'])
            ->assertJsonPath('data.primary_image.medium_path', $image->sizes['medium'])
            ->assertJsonPath('data.images.0.card_path', $image->sizes['card']);

        $this->get('/p/photo-test-serum')->assertOk()->assertSee($image->sizes['medium']);
    }

    public function test_cropping_the_cover_reframes_its_card(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('wide.jpg', 1600, 800)]);
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();
        $image = $product->images->first();
        $oldCard = $image->sizes['card'];

        // The right half of a 2:1 photo is a square.
        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData([
                'id' => $product->id,
                'cover_photo' => (string) $image->id,
                'cover_crop' => json_encode(['x' => 0.5, 'y' => 0, 'w' => 0.5, 'h' => 1]),
            ]))
            ->assertSessionHasNoErrors();

        $image->refresh();
        $this->assertEquals(['x' => 0.5, 'y' => 0, 'w' => 0.5, 'h' => 1], $image->crop);
        $this->assertNotSame($oldCard, $image->sizes['card']);
        Storage::disk('public')->assertMissing($oldCard);
        Storage::disk('public')->assertExists($image->sizes['card']);
        Storage::disk('public')->assertExists($image->path); // the full photo is never cut
    }

    public function test_a_new_photo_can_be_the_cover_and_be_cropped_on_upload(): void
    {
        $this->createWithPhotos([
            UploadedFile::fake()->image('a.jpg', 800, 800),
            UploadedFile::fake()->image('b.jpg', 1200, 600),
        ], [
            'cover_photo' => 'new:1',
            'cover_crop' => json_encode(['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 1]),
        ]);

        [$first, $second] = Product::query()->where('sku', 'PH-1')->firstOrFail()->images->all();

        $this->assertFalse($first->is_primary);
        $this->assertTrue($second->is_primary);
        $this->assertEquals(['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 1], $second->crop);
        $this->assertNull($first->crop);
    }

    public function test_a_crop_is_never_applied_to_a_fallback_cover(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('a.jpg', 800, 800)]);
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();

        // Crop meant for a new photo that didn't arrive: the existing cover stays uncropped.
        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData([
                'id' => $product->id,
                'cover_photo' => 'new:0',
                'cover_crop' => json_encode(['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5]),
            ]))
            ->assertSessionHasNoErrors();

        $this->assertNull($product->images->first()->fresh()->crop);
    }

    public function test_a_frame_outside_the_photo_falls_back_to_centered(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('a.jpg', 800, 800)]);
        $image = Product::query()->where('sku', 'PH-1')->firstOrFail()->images->first();

        app(\App\Services\ProductPhotoService::class)->crop($image, ['x' => 0.8, 'y' => 0, 'w' => 0.5, 'h' => 0.5]);

        $this->assertNull($image->fresh()->crop);
        Storage::disk('public')->assertExists($image->fresh()->sizes['card']);
    }

    public function test_removing_a_photo_deletes_its_copies(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]);
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();
        $image = $product->images->last();

        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData([
                'id' => $product->id,
                'remove_photos' => [$image->id],
            ]))
            ->assertSessionHasNoErrors();

        foreach ($image->sizes as $path) {
            Storage::disk('public')->assertMissing($path);
        }
    }

    public function test_sizes_command_makes_copies_for_older_photos(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('a.jpg')]);
        $image = Product::query()->where('sku', 'PH-1')->firstOrFail()->images->first();
        foreach ($image->sizes as $path) {
            Storage::disk('public')->delete($path);
        }
        $image->forceFill(['sizes' => null])->save();

        // Photos linked by URL can't be resized and keep using their full URL.
        $linked = $image->product->images()->create(['path' => 'https://example.test/x.jpg', 'sort_order' => 9]);

        $this->artisan('photos:sizes')
            ->expectsOutputToContain('Made smaller copies for 1 photo(s). Skipped 1')
            ->assertSuccessful();

        Storage::disk('public')->assertExists($image->fresh()->sizes['card']);
        $this->assertSame('https://example.test/x.jpg', $linked->fresh()->sizeUrl('card'));
    }

    public function test_photo_form_has_the_crop_tool(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('a.jpg')]);
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();

        $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/'.$product->id.'/edit')
            ->assertOk()
            ->assertSee('data-crop-open', false)
            ->assertSee('name="cover_crop"', false)
            ->assertSee('Crop cover photo');
    }

    /**
     * @param  array<int, UploadedFile>  $photos
     */
    private function createWithPhotos(array $photos, array $extra = []): void
    {
        $this->actingAs($this->admin, backpack_guard_name())
            ->post('/admin/product', $this->productData(array_merge(['new_photos' => $photos], $extra)))
            ->assertSessionHasNoErrors();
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
