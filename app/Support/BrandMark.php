<?php

namespace App\Support;

use GdImage;

/**
 * Draws the Findora mark (magnifying glass + sparkle, 48-unit design) with GD.
 * Mirrors resources/views/components/brand-mark.blade.php.
 */
class BrandMark
{
    /**
     * Render the mark as a square image of $size px, with a rounded tile.
     * Rendered at 4x and downsampled for smooth edges.
     */
    public static function render(int $size, bool $rounded = true): GdImage
    {
        $ss = 4;
        $s = $size * $ss;

        $im = imagecreatetruecolor($s, $s);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagealphablending($im, true);

        $bg = imagecolorallocate($im, 0x0f, 0x5c, 0x47);
        $fg = imagecolorallocate($im, 255, 255, 255);
        $spark = imagecolorallocate($im, 0xfb, 0x92, 0x3c);

        $k = $s / 48;
        $p = fn (float $v): int => (int) round($v * $k);

        // tile
        if ($rounded) {
            $r = $p(13);
            imagefilledrectangle($im, $r, 0, $s - $r - 1, $s - 1, $bg);
            imagefilledrectangle($im, 0, $r, $s - 1, $s - $r - 1, $bg);
            foreach ([[$r, $r], [$s - $r - 1, $r], [$r, $s - $r - 1], [$s - $r - 1, $s - $r - 1]] as [$cx, $cy]) {
                imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $bg);
            }
        } else {
            imagefilledrectangle($im, 0, 0, $s - 1, $s - 1, $bg);
        }

        // lens ring
        imagefilledellipse($im, $p(21), $p(21), $p(25), $p(25), $fg);
        imagefilledellipse($im, $p(21), $p(21), $p(16), $p(16), $bg);

        // handle with round caps
        $w = 2.75 * $k;
        [$ax, $ay, $bx, $by] = [28.6 * $k, 28.6 * $k, 36 * $k, 36 * $k];
        $nx = -($by - $ay);
        $ny = $bx - $ax;
        $len = sqrt($nx * $nx + $ny * $ny);
        $nx *= $w / $len;
        $ny *= $w / $len;
        imagefilledpolygon($im, array_map('intval', [
            $ax + $nx, $ay + $ny, $bx + $nx, $by + $ny, $bx - $nx, $by - $ny, $ax - $nx, $ay - $ny,
        ]), $fg);
        imagefilledellipse($im, (int) $ax, (int) $ay, (int) ($w * 2), (int) ($w * 2), $fg);
        imagefilledellipse($im, (int) $bx, (int) $by, (int) ($w * 2), (int) ($w * 2), $fg);

        // sparkle (four cubic curves, centred on the lens)
        $segments = [
            [[21, 15.6], [21.55, 19], [23, 20.45], [26.4, 21]],
            [[26.4, 21], [23, 21.55], [21.55, 23], [21, 26.4]],
            [[21, 26.4], [20.45, 23], [19, 21.55], [15.6, 21]],
            [[15.6, 21], [19, 20.45], [20.45, 19], [21, 15.6]],
        ];
        $points = [];
        foreach ($segments as [$p0, $p1, $p2, $p3]) {
            for ($i = 0; $i < 24; $i++) {
                $t = $i / 24;
                $u = 1 - $t;
                foreach ([0, 1] as $d) {
                    $points[] = (int) round(($u ** 3 * $p0[$d] + 3 * $u * $u * $t * $p1[$d] + 3 * $u * $t * $t * $p2[$d] + $t ** 3 * $p3[$d]) * $k);
                }
            }
        }
        imagefilledpolygon($im, $points, $spark);

        $out = imagecreatetruecolor($size, $size);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $size, $size, $s, $s);
        imagedestroy($im);

        return $out;
    }
}
