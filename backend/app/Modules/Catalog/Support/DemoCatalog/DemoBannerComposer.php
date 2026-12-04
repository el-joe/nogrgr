<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support\DemoCatalog;

use Imagick;
use ImagickDraw;
use ImagickPixel;
use RuntimeException;

/**
 * Composes text-free campaign banners: procedural studio backdrop (gradient, soft glow,
 * rings, floor, confetti) plus our own generated transparent cutouts with contact shadows.
 * Every banner is composed for its final aspect ratio, so nothing is a crop or a stretch.
 */
final class DemoBannerComposer
{
    private const ORDER = ['left' => 1, 'right' => 2, 'wide' => 3, 'main' => 4, 'tiny' => 5, 'x5' => 2, 'x6' => 1];

    /**
     * @param  array<string, mixed>  $spec  banner entry of demo-catalog.json
     * @param  array<string, array<string, float|int>>  $layouts  banner_layouts of demo-catalog.json
     */
    public function compose(array $spec, array $layouts, string $partsDir): Imagick
    {
        [$w, $h] = $spec['out'];
        $pal = $spec['palette'];
        mt_srand((int) $spec['seed']);

        $canvas = new Imagick;
        $canvas->newPseudoImage($w, $h, 'gradient:'.$pal['from'].'-'.$pal['to']);
        $canvas->setImageFormat('png');

        $layout = $layouts[$spec['layout']];
        $items = $spec['items'];
        usort($items, fn ($a, $b) => self::ORDER[$a[1]] <=> self::ORDER[$b[1]]);

        // 1. measure every piece, keep the whole group inside a 6 % safe margin
        $placed = [];
        $minX = PHP_INT_MAX;
        $maxX = 0;

        foreach ($items as [$part, $role]) {
            $file = $partsDir.'/'.$part.'.avif';

            if (! is_file($file)) {
                throw new RuntimeException("Banner part missing: {$file}");
            }

            [$cx, $base, $maxH, $maxW] = $layout[$role];
            $img = new Imagick($file);
            $scale = min($maxH * $h / $img->getImageHeight(), $maxW * $w / $img->getImageWidth());
            $pw = max(1, (int) round($img->getImageWidth() * $scale));
            $ph = max(1, (int) round($img->getImageHeight() * $scale));
            $img->resizeImage($pw, $ph, Imagick::FILTER_LANCZOS, 1);
            $x = (int) round(max(0.06 * $w, min($cx * $w - $pw / 2, 0.94 * $w - $pw)));
            $placed[] = ['img' => $img, 'x' => $x, 'y' => (int) round($base * $h - $ph), 'w' => $pw, 'h' => $ph, 'base' => $base * $h];
            $minX = min($minX, $x);
            $maxX = max($maxX, $x + $pw);
        }

        $gx = ($minX + $maxX) / 2;
        $gw = $maxX - $minX;

        // 2. designed backdrop centred on the product group
        $glow = $pal['glow'];
        $glow[1] = $gx / $w;
        $this->glow($canvas, $glow, $w, $h);
        $this->shapes($canvas, $pal, $spec, $w, $h, $gx);

        if (! empty($pal['floor'])) {
            $this->floor($canvas, $pal['floor'], $w, $h);
        }

        $this->podium($canvas, $pal, $gx, $gw, $placed[0]['base'], $w, $h);

        // 3. products with contact shadows
        foreach ($placed as $p) {
            $this->drop($canvas, $p, $w, $h, $spec['kind'] === 'flash');
        }

        $canvas->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);

        return $canvas;
    }

    /** @param  array{0: string, 1: float, 2: float, 3: float, 4: float}  $glow */
    private function glow(Imagick $canvas, array $glow, int $w, int $h): void
    {
        [$color, $cx, $cy, $r, $alpha] = $glow;
        $radius = $r * $h * 1.5;
        // drawn at 1/8 size so the large blur is smooth, then scaled back up
        $k = 8;
        $sw = (int) ceil($w / $k);
        $sh = (int) ceil($h / $k);
        $layer = $this->layer($sw, $sh);
        $d = new ImagickDraw;
        $d->setFillColor(new ImagickPixel($color));
        $d->setFillAlpha($alpha * 0.8);
        $d->ellipse($cx * $w / $k, $cy * $h / $k, $radius * 0.9 / $k, $h * 0.42 / $k, 0, 360);
        $layer->drawImage($d);
        $layer->blurImage(0, $radius * 0.30 / $k);
        $layer->resizeImage($w, $h, Imagick::FILTER_TRIANGLE, 1);
        $canvas->compositeImage($layer, Imagick::COMPOSITE_OVER, 0, 0);
    }

    /** @param  array<string, mixed>  $pal */
    private function shapes(Imagick $canvas, array $pal, array $spec, int $w, int $h, float $gx): void
    {
        $layer = $this->layer($w, $h);
        $color = $pal['shape'];
        $cx = $gx;
        $cy = 0.48 * $h;
        $base = min($w * 0.5, $h * 0.62);

        // soft disc and two thin rings behind the products
        $this->shape($layer, 'circle', [$cx, $cy, $base * 0.70], $color, 0.08, null, 0, 0);
        $this->shape($layer, 'circle', [$cx, $cy, $base * 0.92], null, 0, $color, 0.30, max(1.5, $h * 0.004));
        $this->shape($layer, 'circle', [$cx, $cy, $base * 1.15], null, 0, $color, 0.18, max(1.5, $h * 0.004));
        $canvas->compositeImage($layer, Imagick::COMPOSITE_OVER, 0, 0);

        // soft bokeh discs for depth
        $bl = $this->layer($w, $h);

        for ($i = 0; $i < 9; $i++) {
            $this->shape($bl, 'circle', [mt_rand(30, 970) / 1000 * $w, mt_rand(60, 760) / 1000 * $h, $h * mt_rand(40, 120) / 2000], $color, mt_rand(16, 32) / 100, null, 0, 0);
        }

        $bl->blurImage(0, max(2, $h * 0.012));
        $canvas->compositeImage($bl, Imagick::COMPOSITE_OVER, 0, 0);

        // confetti (market / flash / coupon): deterministic small shapes
        $confetti = $pal['confetti'] ?? (in_array($spec['kind'], ['flash', 'coupon'], true) ? ['#ffffff', '#ffe08a'] : []);

        if ($confetti !== []) {
            $cl = $this->layer($w, $h);
            $count = $spec['kind'] === 'flash' ? 26 : 34;

            for ($i = 0; $i < $count; $i++) {
                $x = (0.46 + mt_rand(0, 540) / 1000) * $w;
                $y = mt_rand(40, 960) / 1000 * $h;

                if ($spec['kind'] === 'coupon') {
                    $x = mt_rand(30, 970) / 1000 * $w;
                }

                $size = max(3, $h * mt_rand(8, 26) / 1000);
                $fill = $confetti[$i % count($confetti)];
                $alpha = mt_rand(40, 85) / 100;

                if ($i % 3 === 0) {
                    $this->shape($cl, 'circle', [$x, $y, $size / 2], $fill, $alpha, null, 0, 0);
                } else {
                    $this->shape($cl, 'rect', [$x, $y, $x + $size, $y + $size * 0.45], $fill, $alpha, null, 0, 0);
                }
            }

            $canvas->compositeImage($cl, Imagick::COMPOSITE_OVER, 0, 0);
        }
    }

    /**
     * One primitive per ImagickDraw: this ImageMagick build applies the last fill alpha to every primitive of a draw.
     *
     * @param  list<float>  $g
     */
    private function shape(Imagick $layer, string $type, array $g, ?string $fill, float $fillAlpha, ?string $stroke, float $strokeAlpha, float $strokeWidth): void
    {
        $d = new ImagickDraw;

        if ($fill !== null) {
            $d->setFillColor(new ImagickPixel($fill));
            $d->setFillAlpha($fillAlpha);
        } else {
            $d->setFillAlpha(0);
        }

        if ($stroke !== null) {
            $d->setStrokeColor(new ImagickPixel($stroke));
            $d->setStrokeWidth($strokeWidth);
            $d->setStrokeAlpha($strokeAlpha);
        } else {
            $d->setStrokeAlpha(0);
        }

        if ($type === 'circle') {
            $d->circle($g[0], $g[1], $g[0] + $g[2], $g[1]);
        } else {
            $d->rectangle($g[0], $g[1], $g[2], $g[3]);
        }

        $layer->drawImage($d);
    }

    private function floor(Imagick $canvas, string $color, int $w, int $h): void
    {
        $top = (int) round($h * 0.84);
        $layer = $this->layer($w, $h);
        $d = new ImagickDraw;
        $d->setFillColor(new ImagickPixel($color));
        $d->setFillAlpha(0.5);
        $d->rectangle(0, $top, $w, $h);
        $layer->drawImage($d);
        $layer->blurImage(0, $h * 0.012);
        $canvas->compositeImage($layer, Imagick::COMPOSITE_OVER, 0, 0);
    }

    /** @param  array<string, mixed>  $pal */
    private function podium(Imagick $canvas, array $pal, float $gx, float $gw, float $base, int $w, int $h): void
    {
        $layer = $this->layer($w, $h);
        $d = new ImagickDraw;
        $ry = max(6, $h * 0.045);
        $rx = $gw * 0.58;
        $d->setStrokeAlpha(0);
        $d->setFillColor(new ImagickPixel('#000000'));
        $d->setFillAlpha(0.16);
        $d->ellipse($gx, $base + $ry * 0.55, $rx, $ry, 0, 360);
        $d->setFillColor(new ImagickPixel($pal['shape']));
        $d->setFillAlpha(0.30);
        $d->ellipse($gx, $base, $rx, $ry, 0, 360);
        $layer->drawImage($d);
        $layer->blurImage(0, max(1.5, $h * 0.004));
        $canvas->compositeImage($layer, Imagick::COMPOSITE_OVER, 0, 0);
    }

    /** @param  array<string, mixed>  $p */
    private function drop(Imagick $canvas, array $p, int $w, int $h, bool $strip): void
    {
        $layer = $this->layer($w, $h);
        $d = new ImagickDraw;
        $d->setFillColor(new ImagickPixel('#000000'));
        $d->setFillAlpha($strip ? 0.18 : 0.34);
        $ry = max(4, $h * ($strip ? 0.035 : 0.022));
        $d->ellipse($p['x'] + $p['w'] / 2, $p['base'] - $ry * 0.2, $p['w'] * 0.42, $ry, 0, 360);
        $layer->drawImage($d);
        $layer->blurImage(0, $ry * 0.9);
        $canvas->compositeImage($layer, Imagick::COMPOSITE_OVER, 0, 0);
        $canvas->compositeImage($p['img'], Imagick::COMPOSITE_OVER, $p['x'], $p['y']);
    }

    private function layer(int $w, int $h): Imagick
    {
        $l = new Imagick;
        $l->newImage($w, $h, new ImagickPixel('transparent'), 'png');

        return $l;
    }
}
