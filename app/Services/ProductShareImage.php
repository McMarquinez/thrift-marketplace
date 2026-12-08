<?php

namespace App\Services;

use App\Models\Product;
use App\Support\BrandMark;
use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Builds the 1200x630 JPEG shown when a product link is shared in Messenger,
 * Facebook, Viber, etc. Messenger/Facebook do not reliably accept WebP, and the
 * 1.91:1 size fills the whole preview card.
 *
 * Files live at share/{product id}-{version}.jpg on the public disk. The version
 * changes when the cover photo changes, so chat apps that cache by URL pick up
 * the new picture.
 */
class ProductShareImage
{
    public const WIDTH = 1200;
    public const HEIGHT = 630;

    /**
     * Public-disk path of the share image, generating it on first use.
     * Null when the product has no usable cover photo.
     */
    public function pathFor(Product $product): ?string
    {
        $cover = $product->coverImage();

        if (! $cover || Str::startsWith($cover->path, ['http://', 'https://', '//', '/'])) {
            return null;
        }

        $disk = Storage::disk('public');
        $target = sprintf('share/%d-%s.jpg', $product->id, substr(md5($cover->path.'|v2'), 0, 10));

        if ($disk->exists($target)) {
            return $target;
        }

        if (! $disk->exists($cover->path)) {
            return null;
        }

        try {
            $source = imagecreatefromstring($disk->get($cover->path));
            if (! $source) {
                return null;
            }

            $canvas = $this->compose($source);
            imagedestroy($source);

            ob_start();
            imagejpeg($canvas, null, 86);
            $jpeg = (string) ob_get_clean();
            imagedestroy($canvas);

            // drop older versions for this product
            foreach ($disk->files('share') as $old) {
                if (Str::startsWith(basename($old), $product->id.'-')) {
                    $disk->delete($old);
                }
            }

            $disk->put($target, $jpeg);

            return $target;
        } catch (Throwable $e) {
            Log::warning('Could not build share image', ['product' => $product->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    public function urlFor(Product $product): ?string
    {
        $path = $this->pathFor($product);

        return $path ? url(Storage::disk('public')->url($path)) : null;
    }

    private function compose(GdImage $photo): GdImage
    {
        $w = self::WIDTH;
        $h = self::HEIGHT;
        $pw = imagesx($photo);
        $ph = imagesy($photo);

        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, true);

        // Backdrop: the same photo, cropped to fill, heavily blurred and tinted green.
        $scale = max($w / $pw, $h / $ph);
        $cw = (int) ceil($w / $scale);
        $ch = (int) ceil($h / $scale);
        // Shrink hard, then grow back in steps with a blur at each step: a smooth,
        // block-free backdrop without an expensive full-size blur.
        $bw = 40;
        $bh = 21;
        $blur = imagecreatetruecolor($bw, $bh);
        imagecopyresampled($blur, $photo, 0, 0, (int) (($pw - $cw) / 2), (int) (($ph - $ch) / 2), $bw, $bh, $cw, $ch);
        while ($bw < $w) {
            imagefilter($blur, IMG_FILTER_GAUSSIAN_BLUR);
            imagefilter($blur, IMG_FILTER_GAUSSIAN_BLUR);
            $nw = min($w, $bw * 2);
            $nh = min($h, $bh * 2);
            $next = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($next, $blur, 0, 0, 0, 0, $nw, $nh, $bw, $bh);
            imagedestroy($blur);
            [$blur, $bw, $bh] = [$next, $nw, $nh];
        }
        imagecopyresampled($canvas, $blur, 0, 0, 0, 0, $w, $h, $bw, $bh);
        imagedestroy($blur);
        imagefilledrectangle($canvas, 0, 0, $w, $h, imagecolorallocatealpha($canvas, 0x0f, 0x5c, 0x47, 40));

        // Foreground: the whole photo, fitted, on a white card with a soft shadow.
        $pad = 36;
        $maxH = $h - $pad * 2;
        $maxW = $w - 240;
        $fit = min($maxW / $pw, $maxH / $ph);
        $fw = (int) round($pw * $fit);
        $fh = (int) round($ph * $fit);
        $fx = (int) (($w - $fw) / 2);
        $fy = (int) (($h - $fh) / 2);

        for ($i = 14; $i >= 1; $i--) {
            imagefilledrectangle($canvas, $fx - $i, $fy - $i + 8, $fx + $fw + $i, $fy + $fh + $i + 8, imagecolorallocatealpha($canvas, 0, 0, 0, 122));
        }
        imagefilledrectangle($canvas, $fx - 8, $fy - 8, $fx + $fw + 7, $fy + $fh + 7, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $photo, $fx, $fy, 0, 0, $fw, $fh, $pw, $ph);

        // Findora mark, bottom-right.
        $markSize = 76;
        $mark = BrandMark::render($markSize);
        imagecopy($canvas, $mark, $w - $markSize - 28, $h - $markSize - 28, 0, 0, $markSize, $markSize);
        imagedestroy($mark);

        return $canvas;
    }
}
