<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Platforms of "Generate social media posts" (VEN-010c, as the old project plus Snapchat; Pinterest and Telegram added by the approved design, decision #218),
 * with the caption rules sent to the model.
 */
enum SocialPlatform: string
{
    use HasEnumHelpers;

    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case X = 'x';
    case TikTok = 'tiktok';
    case Snapchat = 'snapchat';
    case LinkedIn = 'linkedin';
    case Pinterest = 'pinterest';
    case Telegram = 'telegram';

    public function maxCaption(): int
    {
        return match ($this) {
            self::Facebook, self::Instagram, self::TikTok => 2200,
            self::X => 280,
            self::Snapchat => 250,
            self::LinkedIn => 3000,
            self::Pinterest => 500,
            self::Telegram => 4096,
        };
    }

    public function maxHashtags(): int
    {
        return match ($this) {
            self::Instagram => 12,
            self::TikTok => 6,
            self::Facebook, self::LinkedIn => 5,
            self::X, self::Snapchat, self::Telegram => 3,
            self::Pinterest => 8,
        };
    }

    public function style(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook post: friendly and conversational, 2-3 short paragraphs, one clear call to action, few emojis.',
            self::Instagram => 'Instagram feed post: warm storytelling hook, 2-4 short lines, emojis allowed, call to action to shop via the link in bio.',
            self::X => 'X (Twitter) post: one or two crisp sentences, must fit 280 characters INCLUDING hashtags and the link.',
            self::TikTok => 'TikTok video caption: punchy, trend-aware first line, very short, one call to action.',
            self::Snapchat => 'Snapchat story text: casual, very short, playful.',
            self::LinkedIn => 'LinkedIn post: professional and benefit-led, 2-3 short paragraphs, no slang, at most one emoji.',
            self::Pinterest => 'Pinterest pin description: keyword-rich and inspiring, 2-3 short sentences that help the pin be found in search.',
            self::Telegram => 'Telegram channel post: clear and friendly, a short headline line then 2-3 short lines, one call to action.',
        };
    }
}
