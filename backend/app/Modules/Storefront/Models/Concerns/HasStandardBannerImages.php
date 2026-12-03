<?php

namespace App\Modules\Storefront\Models\Concerns;

use App\Modules\Storefront\Enums\BannerPlacement;

/**
 * Standard banner sizes (decision #214) on a central or store banner: whether the stored
 * desktop / phone images have the placement's standard shape, and the "Re-upload at …"
 * note the panel lists show for older banners (they keep working, shown whole over a
 * blurred copy).
 *
 * @property BannerPlacement $placement
 * @property int|null $image_width
 * @property int|null $image_height
 * @property string|null $mobile_image_path
 * @property int|null $mobile_image_width
 * @property int|null $mobile_image_height
 */
trait HasStandardBannerImages
{
    public function desktopIsStandard(): bool
    {
        return $this->placement->size()->matches($this->image_width, $this->image_height, 'desktop');
    }

    public function phoneIsStandard(): bool
    {
        return $this->mobile_image_path !== null
            && $this->placement->size()->matches($this->mobile_image_width, $this->mobile_image_height, 'phone');
    }

    /**
     * Null when both images match; else the translated "Re-upload at …" note.
     */
    public function reuploadNote(): ?string
    {
        $desktop = $this->desktopIsStandard();
        $phone = $this->phoneIsStandard();

        if ($desktop && $phone) {
            return null;
        }

        $size = $this->placement->size();
        $format = static fn (array $box): string => $box[0].' × '.$box[1];

        if (! $desktop && ! $phone) {
            return __('ui.banner_image.reupload_both', ['desktop' => $format($size->desktop()), 'phone' => $format($size->phone())]);
        }

        [$width, $height] = $desktop ? $size->phone() : $size->desktop();

        return __('ui.banner_image.reupload', ['width' => $width, 'height' => $height]).' ('.__($desktop ? 'ui.banner_image.phone' : 'ui.banner_image.desktop').')';
    }
}
