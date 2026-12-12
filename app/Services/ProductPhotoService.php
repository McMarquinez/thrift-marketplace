<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use GdImage;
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
 *
 * Each photo also gets smaller copies so pages don't download the full one:
 *   card    600×600 square: shop grid, spotlight, cart, add-ons, admin list.
 *           Framed by the photo's crop if one was chosen, else centered.
 *   square  1000×1000, framed like the card: the big photo in the quick view
 *           and on the product page, so it matches the crop.
 *   medium  1000px on the longest side, uncropped.
 * The full 1600px photo is kept for link previews and as the source for the
 * copies, so a photo can be re-cropped any time without losing quality.
 */
class ProductPhotoService
{
    public const DISK = 'public';
    public const MAX_SIDE = 1600;
    public const QUALITY = 82;

    public const CARD_SIDE = 600;
    public const MEDIUM_SIDE = 1000;
    public const SQUARE_SIDE = 1000;
    public const SIZE_QUALITY = 80;

    /**
     * Apply everything the product form sent: removals, new uploads, cover choice, crops.
     *
     * Photos are named by their id, or "new:N" for the Nth photo uploaded now.
     * Each photo keeps its own crop; choosing the cover never moves a crop.
     *
     * @param  array<int, UploadedFile>  $uploads
     * @param  array<int, int|string>  $removeIds
     * @param  array<int|string, mixed>  $crops  photo id or "new:N" => {x, y, w, h} as fractions
     * @param  list<int|string>|null  $order  photo ids and "new:N" in the order to show them; null keeps the order
     */
    public function sync(Product $product, array $uploads = [], array $removeIds = [], int|string|null $coverId = null, array $crops = [], ?array $order = null): void
    {
        $this->remove($product, $removeIds);

        $added = [];
        foreach (array_values($uploads) as $index => $upload) {
            if ($upload instanceof UploadedFile && $upload->isValid()) {
                $added[$index] = $this->add($product, $upload);
            }
        }

        $resolve = function (int|string|null $key) use ($added): ?int {
            $key = (string) ($key ?? '');
            if (Str::startsWith($key, 'new:')) {
                return ($added[(int) Str::after($key, 'new:')] ?? null)?->id;
            }

            return ctype_digit($key) ? (int) $key : null;
        };

        if ($order !== null) {
            $this->reorder($product, array_map($resolve, $order));
        }

        $this->setCover($product, $resolve($coverId));

        // Each crop goes only to the photo it was drawn on: one of this
        // product's photos that still exists (never a stand-in).
        $images = $product->images()->get()->keyBy('id');
        foreach ($crops as $key => $crop) {
            $id = $resolve($key);
            $image = $id !== null ? $images->get($id) : null;
            if ($image && is_array($crop)) {
                $this->crop($image, $crop);
            }
        }
    }

    public function add(Product $product, UploadedFile $file): ProductImage
    {
        $path = sprintf('products/%d/%s.webp', $product->id, Str::lower((string) Str::ulid()));

        $image = $this->load((string) $file->getRealPath(), (string) $file->getMimeType());
        $image = $this->fit($image, self::MAX_SIDE);
        Storage::disk(self::DISK)->put($path, $this->encode($image, self::QUALITY));

        $record = $product->images()->create([
            'path' => $path,
            'alt_text' => $product->name,
            // Plain query (no relation ordering) so MAX() is valid under strict MySQL.
            'sort_order' => ((int) ProductImage::query()->where('product_id', $product->id)->max('sort_order')) + 1,
            'is_primary' => false,
        ]);

        $this->makeSizes($record, $image);
        imagedestroy($image);

        return $record;
    }

    /**
     * Frame the square card copy. Fractions of the photo's width and height;
     * null (or a frame that doesn't fit) goes back to a centered square.
     *
     * @param  array<string, mixed>|null  $crop
     */
    public function crop(ProductImage $image, ?array $crop): void
    {
        $image->crop = $this->cleanCrop($crop);
        $image->save();

        $this->makeSizes($image);
    }

    /**
     * (Re)make the smaller copies of one photo from its full-size file.
     * Photos linked by URL, or whose file is missing, are left as they are.
     */
    public function makeSizes(ProductImage $image, ?GdImage $source = null): bool
    {
        $disk = Storage::disk(self::DISK);

        if ($source === null) {
            if (! $this->isLocalPath($image->path) || ! $disk->exists($image->path)) {
                return false;
            }
            $source = @imagecreatefromstring((string) $disk->get($image->path));
            if ($source === false) {
                return false;
            }
            $ownSource = true;
        }

        $old = (array) ($image->sizes ?? []);
        // A new name each time, so browsers and CDNs never show a stale crop.
        $stamp = Str::lower(Str::random(6));
        $base = Str::beforeLast($image->path, '.webp');

        $card = $this->squareCard($source, $image->crop, self::CARD_SIDE);
        $square = $this->squareCard($source, $image->crop, self::SQUARE_SIDE);
        $medium = $this->fit($this->copy($source), self::MEDIUM_SIDE);

        $sizes = [
            'card' => "{$base}-card-{$stamp}.webp",
            'square' => "{$base}-sq-{$stamp}.webp",
            'medium' => "{$base}-md-{$stamp}.webp",
        ];
        $disk->put($sizes['card'], $this->encode($card, self::SIZE_QUALITY));
        $disk->put($sizes['square'], $this->encode($square, self::SIZE_QUALITY));
        $disk->put($sizes['medium'], $this->encode($medium, self::SIZE_QUALITY));
        imagedestroy($card);
        imagedestroy($square);
        imagedestroy($medium);

        if (! empty($ownSource)) {
            imagedestroy($source);
        }

        $image->forceFill(['sizes' => $sizes])->save();

        foreach ($old as $path) {
            if (is_string($path) && $this->isLocalPath($path) && ! in_array($path, $sizes, true)) {
                $disk->delete($path);
            }
        }

        return true;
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
            $files = array_merge([$image->path], array_values((array) ($image->sizes ?? [])));
            foreach ($files as $path) {
                if (is_string($path) && $this->isLocalPath($path)) {
                    Storage::disk(self::DISK)->delete($path);
                }
            }
            $image->delete();
        });
    }

    /**
     * Number the product's photos in the given order (ids of other products
     * and unknown ids are ignored); photos left out keep their order, after.
     *
     * @param  array<int, int|null>  $ids
     */
    public function reorder(Product $product, array $ids): void
    {
        $images = $product->images()->reorder()->orderBy('sort_order')->orderBy('id')->pluck('id')->all();
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => in_array($id, $images, true))));
        $ordered = [...$ids, ...array_values(array_diff($images, $ids))];

        DB::transaction(function () use ($ordered): void {
            foreach ($ordered as $index => $id) {
                ProductImage::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });
    }

    /**
     * Exactly one cover per product: the chosen one, else the current one, else the first photo.
     */
    public function setCover(Product $product, ?int $coverId = null): ?ProductImage
    {
        $images = $product->images()->orderBy('sort_order')->orderBy('id')->get();
        if ($images->isEmpty()) {
            return null;
        }

        $cover = ($coverId ? $images->firstWhere('id', $coverId) : null)
            ?? $images->firstWhere('is_primary', true)
            ?? $images->first();

        DB::transaction(function () use ($product, $cover): void {
            $product->images()->where('id', '!=', $cover->id)->update(['is_primary' => false]);
            $cover->forceFill(['is_primary' => true])->save();
        });

        return $cover;
    }

    /**
     * @param  array<string, mixed>|null  $crop
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    private function cleanCrop(?array $crop): ?array
    {
        if ($crop === null) {
            return null;
        }

        $values = [];
        foreach (['x', 'y', 'w', 'h'] as $key) {
            if (! isset($crop[$key]) || ! is_numeric($crop[$key])) {
                return null;
            }
            $values[$key] = round((float) $crop[$key], 5);
        }

        if ($values['w'] <= 0 || $values['h'] <= 0 || $values['w'] > 1 || $values['h'] > 1
            || $values['x'] < 0 || $values['y'] < 0
            || $values['x'] + $values['w'] > 1.0001 || $values['y'] + $values['h'] > 1.0001) {
            return null;
        }

        return $values;
    }

    /**
     * A square copy: the crop frame if set, otherwise the centered square,
     * at most $maxSide pixels (never scaled up).
     *
     * @param  array<string, mixed>|null  $crop
     */
    private function squareCard(GdImage $source, ?array $crop, int $maxSide): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $crop = $this->cleanCrop($crop);

        if ($crop !== null) {
            // Fractions to pixels; the frame is square, so take the smaller side to absorb rounding.
            $side = (int) floor(min($crop['w'] * $width, $crop['h'] * $height));
            $x = (int) round($crop['x'] * $width);
            $y = (int) round($crop['y'] * $height);
        } else {
            $side = min($width, $height);
            $x = intdiv($width - $side, 2);
            $y = intdiv($height - $side, 2);
        }

        $side = max(1, min($side, $width, $height));
        $x = max(0, min($x, $width - $side));
        $y = max(0, min($y, $height - $side));

        $target = min($maxSide, $side);
        $card = imagecreatetruecolor($target, $target);
        imagealphablending($card, false);
        imagesavealpha($card, true);
        imagefill($card, 0, 0, imagecolorallocatealpha($card, 0, 0, 0, 127));
        imagecopyresampled($card, $source, 0, 0, $x, $y, $target, $target, $side, $side);

        return $card;
    }

    private function isLocalPath(string $path): bool
    {
        return ! Str::startsWith($path, ['http://', 'https://', '//', '/']);
    }

    private function load(string $sourcePath, string $mime): GdImage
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

        imagepalettetotruecolor($image);

        return $image;
    }

    /**
     * Scale down so the longest side is at most $maxSide. Never scales up.
     */
    private function fit(GdImage $image, int $maxSide): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $maxSide / max($width, $height));

        if ($scale >= 1) {
            return $image;
        }

        $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
        imagedestroy($image);

        return $resized;
    }

    private function copy(GdImage $image): GdImage
    {
        $copy = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopy($copy, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $copy;
    }

    private function encode(GdImage $image, int $quality): string
    {
        imagealphablending($image, true);
        imagesavealpha($image, true);

        ob_start();
        imagewebp($image, null, $quality);

        return (string) ob_get_clean();
    }
}
