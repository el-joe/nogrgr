<?php

namespace App\Modules\Ai\Enums;

/**
 * Step 1 "Where will it run?" of the Ad Studio: placements set the safe areas and the
 * caption style; the first one also sizes the social caption and hashtags.
 */
enum VideoAdPlacement: string
{
    case Instagram = 'instagram';
    case TikTok = 'tiktok';
    case YouTube = 'youtube';
    case Facebook = 'facebook';
    case Snapchat = 'snapchat';

    public function label(): string
    {
        return (string) __('ai::ad_studio.studio.placements.'.$this->value);
    }

    /** Matching platform of the ad row (caption length, hashtags, library filter). */
    public function platform(VideoAdAspect $aspect): VideoAdPlatform
    {
        return match ($this) {
            self::Instagram => $aspect === VideoAdAspect::Vertical ? VideoAdPlatform::InstagramReels : VideoAdPlatform::InstagramFeed,
            self::TikTok => VideoAdPlatform::TikTok,
            self::YouTube => VideoAdPlatform::YouTubeShorts,
            self::Facebook => VideoAdPlatform::Facebook,
            self::Snapchat => VideoAdPlatform::Snapchat,
        };
    }

    /** Icon of the network badge (resources/svg/icons). */
    public function icon(): string
    {
        return 'social-'.$this->value;
    }
}
