<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stores product photos on the public disk.
 *
 * Phone photos are large and often rotated via EXIF, so every upload is
 * re-encoded: orientation fixed, longest side capped, saved as WebP.
 */
class ProductPhotoService
{
    public const DISK = 'public';
    public const MAX_SIDE = 1600;
    public const QUALITY = 82;

    /**
     * Apply everything the product form sent: removals, new uploads, cover choice.
     *
     * @param  array<int, UploadedFile>  $uploads
     * @param  array<int, int|string>  $removeIds
     */
    public function sync(Product $product, array $uploads = [], array $removeIds = [], int|string|null $coverId = null): void
    {
        $this->remove($product, $removeIds);

        foreach ($uploads as $upload) {
            if ($upload instanceof UploadedFile && $upload->isValid()) {
                $this->add($product, $upload);
            }
        }

        $this->setCover($product, $coverId !== null && $coverId !== '' ? (int) $coverId : null);
    }

    public function add(Product $product, UploadedFile $file): ProductImage
    {
        $path = sprintf('products/%d/%s.webp', $product->id, Str::lower((string) Str::ulid()));

        Storage::disk(self::DISK)->put($path, $this->toWebp($file->getRealPath(), (string) $file->getMimeType()));

        return $product->images()->create([
            'path' => $path,
            'alt_text' => $product->name,
            // Plain query (no relation ordering) so MAX() is valid under strict MySQL.
            'sort_order' => ((int) ProductImage::query()->where('product_id', $product->id)->max('sort_order')) + 1,
            'is_primary' => false,
        ]);
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    public function remove(Product $product, array $ids): void
    {
        $ids = array_filter(array_map('intval', $ids));
        if ($ids === []) {
            return;
        }

        $product->images()->whereIn('id', $ids)->get()->each(function (ProductImage $image): void {
            if ($this->isLocalPath($image->path)) {
                Storage::disk(self::DISK)->delete($image->path);
            }
            $image->delete();
        });
    }

    /**
     * Exactly one cover per product: the chosen one, else the current one, else the first photo.
     */
    public function setCover(Product $product, ?int $coverId = null): void
    {
        $images = $product->images()->orderBy('sort_order')->orderBy('id')->get();
        if ($images->isEmpty()) {
            return;
        }

        $cover = ($coverId ? $images->firstWhere('id', $coverId) : null)
            ?? $images->firstWhere('is_primary', true)
            ?? $images->first();

        DB::transaction(function () use ($product, $cover): void {
            $product->images()->where('id', '!=', $cover->id)->update(['is_primary' => false]);
            $cover->forceFill(['is_primary' => true])->save();
        });
    }

    private function isLocalPath(string $path): bool
    {
        return ! Str::startsWith($path, ['http://', 'https://', '//', '/']);
    }

    private function toWebp(string $sourcePath, string $mime): string
    {
        $raw = file_get_contents($sourcePath);
        $image = $raw !== false ? @imagecreatefromstring($raw) : false;

        if ($image === false) {
            throw new RuntimeException('This photo could not be read. Please use a JPG, PNG or WebP image.');
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($sourcePath)['Orientation'] ?? 1);
            $image = match ($orientation) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => $image,
            };
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_SIDE / max($width, $height));

        if ($scale < 1) {
            $resized = imagescale($image, (int) round($width * $scale), (int) round($height * $scale), IMG_BICUBIC);
            imagedestroy($image);
            $image = $resized;
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        ob_start();
        imagewebp($image, null, self::QUALITY);
        $webp = (string) ob_get_clean();
        imagedestroy($image);

        return $webp;
    }
}
