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

        $this->assertSame(['card', 'square', 'medium'], array_keys($image->sizes));
        [$cardW, $cardH] = getimagesizefromstring($disk->get($image->sizes['card']));
        [$squareW, $squareH] = getimagesizefromstring($disk->get($image->sizes['square']));
        [$mediumW, $mediumH] = getimagesizefromstring($disk->get($image->sizes['medium']));

        $this->assertSame([600, 600], [$cardW, $cardH]);
        $this->assertSame([1000, 1000], [$squareW, $squareH]);
        $this->assertSame([1000, 667], [$mediumW, $mediumH]);

        // Shop cards and the admin list use the small copy; the API offers every size.
        $this->assertStringEndsWith($image->sizes['card'], $image->product->coverImageUrl());
        $this->getJson('/api/products/photo-test-serum')
            ->assertJsonPath('data.primary_image.card_path', $image->sizes['card'])
            ->assertJsonPath('data.primary_image.medium_path', $image->sizes['medium'])
            ->assertJsonPath('data.primary_image.square_path', $image->sizes['square'])
            ->assertJsonPath('data.images.0.card_path', $image->sizes['card']);

        // The big square photo on the product page is the cropped square copy.
        $this->get('/p/photo-test-serum')->assertOk()->assertSee($image->sizes['square']);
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

    public function test_each_photo_keeps_its_own_crop_and_the_cover_stays(): void
    {
        $this->createWithPhotos([
            UploadedFile::fake()->image('a.jpg', 1600, 800),
            UploadedFile::fake()->image('b.jpg', 1600, 800),
            UploadedFile::fake()->image('c.jpg', 800, 1600),
        ]);
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();
        [$a, $b, $c] = $product->images->all();
        $this->assertTrue($a->is_primary);
        $cards = [$a->sizes['card'], $b->sizes['card'], $c->sizes['card']];

        // Crop all three, the last one last; the first photo stays the cover.
        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData([
                'id' => $product->id,
                'cover_photo' => (string) $a->id,
                'photo_crops' => json_encode([
                    $a->id => ['x' => 0.5, 'y' => 0, 'w' => 0.5, 'h' => 1],
                    $b->id => ['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 1],
                    $c->id => ['x' => 0, 'y' => 0.5, 'w' => 1, 'h' => 0.5],
                ]),
            ]))
            ->assertSessionHasNoErrors();

        [$a, $b, $c] = [$a->fresh(), $b->fresh(), $c->fresh()];
        $this->assertTrue($a->is_primary, 'cropping never moves the cover');
        $this->assertFalse($c->is_primary);
        $this->assertEquals(['x' => 0.5, 'y' => 0, 'w' => 0.5, 'h' => 1], $a->crop);
        $this->assertEquals(['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 1], $b->crop);
        $this->assertEquals(['x' => 0, 'y' => 0.5, 'w' => 1, 'h' => 0.5], $c->crop);

        // Every photo got a freshly framed card.
        foreach ([$a, $b, $c] as $i => $image) {
            $this->assertNotSame($cards[$i], $image->sizes['card']);
            Storage::disk('public')->assertExists($image->sizes['card']);
        }
    }

    public function test_new_photos_can_each_be_cropped_on_upload_without_moving_the_cover(): void
    {
        $this->createWithPhotos([
            UploadedFile::fake()->image('a.jpg', 800, 800),
            UploadedFile::fake()->image('b.jpg', 1200, 600),
            UploadedFile::fake()->image('c.jpg', 1200, 600),
        ], [
            'cover_photo' => 'new:0',
            'photo_crops' => json_encode([
                'new:1' => ['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 1],
                'new:2' => ['x' => 0.5, 'y' => 0, 'w' => 0.5, 'h' => 1],
            ]),
        ]);

        [$first, $second, $third] = Product::query()->where('sku', 'PH-1')->firstOrFail()->images->all();

        $this->assertTrue($first->is_primary);
        $this->assertNull($first->crop);
        $this->assertEquals(['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 1], $second->crop);
        $this->assertEquals(['x' => 0.5, 'y' => 0, 'w' => 0.5, 'h' => 1], $third->crop);
    }

    public function test_crops_for_other_products_photos_are_ignored(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('a.jpg', 800, 800)]);
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();
        $other = Product::query()->create([
            'sku' => 'OTHER-1', 'name' => 'Other', 'slug' => 'other', 'price' => 100,
            'stock_quantity' => 1, 'condition' => 'new', 'status' => Product::STATUS_PUBLISHED,
            'category_id' => $product->category_id,
        ]);
        $foreign = $other->images()->create(['path' => 'products/x.webp', 'sort_order' => 1]);

        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData([
                'id' => $product->id,
                'photo_crops' => json_encode([$foreign->id => ['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5]]),
            ]))
            ->assertSessionHasNoErrors();

        $this->assertNull($foreign->fresh()->crop);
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

    public function test_the_big_square_photo_follows_the_crop(): void
    {
        // Left half red, right half blue: crop the right half and the square copy is all blue.
        $source = imagecreatetruecolor(1600, 800);
        imagefilledrectangle($source, 0, 0, 799, 799, imagecolorallocate($source, 255, 0, 0));
        imagefilledrectangle($source, 800, 0, 1599, 799, imagecolorallocate($source, 0, 0, 255));
        $file = tempnam(sys_get_temp_dir(), 'pp').'.png';
        imagepng($source, $file);

        $this->createWithPhotos([new UploadedFile($file, 'halves.png', 'image/png', null, true)]);
        $image = Product::query()->where('sku', 'PH-1')->firstOrFail()->images->first();
        app(\App\Services\ProductPhotoService::class)->crop($image, ['x' => 0.5, 'y' => 0, 'w' => 0.5, 'h' => 1]);
        $image->refresh();

        $square = imagecreatefromstring(Storage::disk('public')->get($image->sizes['square']));
        $this->assertSame([800, 800], [imagesx($square), imagesy($square)]); // never scaled up
        foreach ([[5, 5], [400, 400], [790, 790]] as [$x, $y]) {
            $rgb = imagecolorat($square, $x, $y);
            $this->assertLessThan(60, ($rgb >> 16) & 0xFF, 'no red from the left half');
            $this->assertGreaterThan(190, $rgb & 0xFF, 'blue from the cropped right half');
        }
    }

    public function test_photos_made_before_the_square_copy_fall_back_to_medium_and_get_one_from_the_command(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('a.jpg', 1200, 800)]);
        $image = Product::query()->where('sku', 'PH-1')->firstOrFail()->images->first();
        $image->forceFill(['sizes' => ['card' => $image->sizes['card'], 'medium' => $image->sizes['medium']]])->save();

        $this->assertSame($image->sizes['medium'], $image->fresh()->sizePath('square'));

        $this->artisan('photos:sizes')->expectsOutputToContain('Made smaller copies for 1 photo(s)')->assertSuccessful();
        Storage::disk('public')->assertExists($image->fresh()->sizes['square']);
        $this->artisan('photos:sizes')->expectsOutputToContain('Made smaller copies for 0 photo(s)')->assertSuccessful();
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
            ->assertSee('name="photo_crops"', false)
            ->assertSee('Crop photo');
    }

    /**
     * @param  array<int, UploadedFile>  $photos
     */
    public function test_photos_can_be_reordered_with_new_ones_placed_between(): void
    {
        $this->createWithPhotos([
            UploadedFile::fake()->image('a.jpg'),
            UploadedFile::fake()->image('b.jpg'),
            UploadedFile::fake()->image('c.jpg'),
        ]);
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();
        [$a, $b, $c] = $product->images->all();

        // C first (and so the cover), a new photo second, then A; B was left out.
        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData([
                'id' => $product->id,
                'new_photos' => [UploadedFile::fake()->image('d.jpg')],
                'cover_photo' => (string) $c->id,
                'photo_order' => json_encode([(string) $c->id, 'new:0', (string) $a->id, '999999']),
            ]))
            ->assertSessionHasNoErrors();

        $images = $product->fresh()->images;
        $this->assertSame([$c->id, $images[1]->id, $a->id, $b->id], $images->pluck('id')->all());
        $this->assertNotContains($images[1]->id, [$a->id, $b->id, $c->id]);
        $this->assertTrue($images[0]->is_primary);
        $this->assertSame(1, $images->where('is_primary', true)->count());
    }

    public function test_saving_without_an_order_keeps_the_photo_order(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]);
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();
        $before = $product->images->pluck('id')->all();

        $this->actingAs($this->admin, backpack_guard_name())
            ->put('/admin/product/'.$product->id, $this->productData(['id' => $product->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($before, $product->fresh()->images->pluck('id')->all());
    }

    public function test_photos_field_offers_drag_to_reorder(): void
    {
        $this->createWithPhotos([UploadedFile::fake()->image('a.jpg')]);
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();

        $this->actingAs($this->admin, backpack_guard_name())
            ->get('/admin/product/'.$product->id.'/edit')
            ->assertOk()
            ->assertSee('name="photo_order"', false)
            ->assertSee('pp-grip', false);
    }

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
