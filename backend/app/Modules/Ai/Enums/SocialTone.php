<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Tone of "Generate social media posts" (approved design 341:10698, decision #218), with the
 * instruction sent to the model.
 */
enum SocialTone: string
{
    use HasEnumHelpers;

    case Friendly = 'friendly';
    case Professional = 'professional';
    case Luxury = 'luxury';
    case Playful = 'playful';
    case Urgent = 'urgent';

    public function instruction(): string
    {
        return match ($this) {
            self::Friendly => 'Tone: friendly and upbeat, warm and positive.',
            self::Professional => 'Tone: professional, clear and trustworthy, no slang.',
            self::Luxury => 'Tone: premium and elegant, refined wording, few emojis.',
            self::Playful => 'Tone: playful and fun, light humour, emojis welcome.',
            self::Urgent => 'Tone: urgent and sales-driven, a clear reason to buy now — but never invent discounts, deadlines or prices.',
        };
    }
}
