<?php

namespace App\Modules\Ai\Enums;

/**
 * Step 1 "Format" of the Ad Studio (design 345:11647): a video in one frame size, or an
 * image ad = a set of still banners in 1:1, 4:5 and 9:16.
 */
enum VideoAdFormat: string
{
    case Video = 'video';
    case Image = 'image';

    public function label(): string
    {
        return (string) __('ai::ad_studio.studio.formats.'.$this->value);
    }

    /**
     * Banner sizes of an image ad set.
     *
     * @return list<VideoAdAspect>
     */
    public static function imageSet(): array
    {
        return [VideoAdAspect::Square, VideoAdAspect::Portrait, VideoAdAspect::Vertical];
    }
}
