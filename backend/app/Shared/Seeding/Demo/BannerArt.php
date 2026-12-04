<?php

namespace App\Shared\Seeding\Demo;

use App\Shared\Media\BannerSize;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;

/**
 * Banner art from the demo pack: `banners/<key>-desktop.avif` + `banners/<key>-phone.avif`
 * (older packs: `banners/<key>.avif` desktop only). Every file is checked against the standard
 * size of its slot (BannerSize, decision #214: same minimum and shape as a panel upload), so a
 * seeded banner never shows the panel's "non-standard size" warning. A missing phone file or a
 * non-standard image is skipped with a clear warning instead of seeding a wrong banner.
 */
final class BannerArt
{
    public function __construct(private readonly DemoContext $ctx, private readonly ImageOptimizer $optimizer) {}

    /**
     * Stores both images on `$disk` and returns the banner columns, or null when the pack has no valid desktop image.
     *
     * @return array{image_path: string, image_width: int|null, image_height: int|null, mobile_image_path: string|null, mobile_image_width: int|null, mobile_image_height: int|null}|null
     */
    public function store(string $key, BannerSize $size, string $directory, string $name, string $disk = 'public'): ?array
    {
        $desktop = $this->file($key, 'desktop', $size);

        if ($desktop === null) {
            return null;
        }

        $image = $this->optimizer->storeLocal($desktop, $directory, $disk, ImagePlacement::Banner, $name);
        $phone = $this->file($key, 'phone', $size);
        $mobile = $phone !== null ? $this->optimizer->storeLocal($phone, $directory, $disk, ImagePlacement::BannerMobile, $name.'-mobile') : null;

        return [
            'image_path' => $image->path, 'image_width' => $image->width, 'image_height' => $image->height,
            'mobile_image_path' => $mobile?->path, 'mobile_image_width' => $mobile?->width, 'mobile_image_height' => $mobile?->height,
        ];
    }

    /**
     * Flash sale columns (desktop strip + phone strip).
     *
     * @return array<string, int|string|null>|null
     */
    public function flash(string $key, string $directory, string $name): ?array
    {
        $desktop = $this->file($key, 'desktop', BannerSize::FlashSale);

        if ($desktop === null) {
            return null;
        }

        $image = $this->optimizer->storeLocal($desktop, $directory, 'public', ImagePlacement::FlashSale, $name);
        $phone = $this->file($key, 'phone', BannerSize::FlashSale);
        $mobile = $phone !== null ? $this->optimizer->storeLocal($phone, $directory, 'public', ImagePlacement::BannerMobile, $name.'-mobile') : null;

        return [
            'banner_path' => $image->path, 'banner_width' => $image->width, 'banner_height' => $image->height,
            'mobile_banner_path' => $mobile?->path, 'mobile_banner_width' => $mobile?->width, 'mobile_banner_height' => $mobile?->height,
        ];
    }

    private function file(string $key, string $device, BannerSize $size): ?string
    {
        $candidates = $device === 'desktop' ? ['banners/'.$key.'-desktop.avif', 'banners/'.$key.'.avif'] : ['banners/'.$key.'-phone.avif'];
        $relative = null;

        foreach ($candidates as $candidate) {
            if ($this->ctx->pack->has($candidate)) {
                $relative = $candidate;

                break;
            }
        }

        if ($relative === null) {
            $this->ctx->warn("Banner {$key}: no {$device} image in the pack".($device === 'phone' ? ' (the banner is seeded without phone art)' : ' (banner skipped)').'.');

            return null;
        }

        $absolute = $this->ctx->pack->absolute($relative);
        $info = @getimagesize($absolute);
        $problem = $size->problem($info[0] ?? null, $info[1] ?? null, $device);

        if ($problem !== null) {
            [$minWidth, $minHeight] = $size->for($device);
            $this->ctx->warn(sprintf('Banner %s %s image %dx%d is %s for %s (needs %dx%d, %s): %s.', $key, $device, $info[0] ?? 0, $info[1] ?? 0, $problem === 'small' ? 'too small' : 'the wrong shape', $size->value, $minWidth, $minHeight, $size->ratioLabel($device), $device === 'desktop' ? 'banner skipped' : 'phone art skipped'));

            return null;
        }

        return $absolute;
    }
}
