<?php

namespace App\Modules\Ai\Enums;

use App\Modules\Billing\Enums\PlanLimit;
use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * What an AI call was made for (AI usage log, Admin › Reports › AI usage).
 */
enum AiFeature: string
{
    use HasEnumHelpers;

    case StoreTranslation = 'store_translation';
    case DeltaTranslation = 'delta_translation';
    case ProductTranslation = 'product_translation';
    case CatalogTranslation = 'catalog_translation';
    case StaticKeyTranslation = 'static_key_translation';
    case StoreTextSuggestion = 'store_text_suggestion';
    case ImageIndex = 'image_index';
    case ImageSearch = 'image_search';
    case PriceFinder = 'price_finder';
    case SocialPost = 'social_post';
    case LogoGeneration = 'logo_generation';
    case VideoAd = 'video_ad';
    case AdScript = 'ad_script';
    case AdImages = 'ad_images';

    /**
     * Monthly plan quota a call of this feature counts against (null = not metered:
     * translations are bought per language, indexing is a platform cost).
     */
    public function planLimit(): ?PlanLimit
    {
        return match ($this) {
            self::ImageSearch => PlanLimit::ImageSearches,
            self::PriceFinder, self::SocialPost, self::AdImages => PlanLimit::AiCalls,
            self::LogoGeneration => PlanLimit::AiLogos,
            self::VideoAd => PlanLimit::AiAds,
            default => null,
        };
    }

    /**
     * Monthly run quota of the tool itself, checked on top of planLimit() (decision #218:
     * social post runs, price data runs — each queued run / country fetch is one usage row).
     */
    public function runLimit(): ?PlanLimit
    {
        return match ($this) {
            self::SocialPost => PlanLimit::AiSocialRuns,
            self::PriceFinder => PlanLimit::AiPriceRuns,
            default => null,
        };
    }

    /**
     * Features metered by a plan quota (the shared one or a tool's own run quota).
     *
     * @return list<self>
     */
    public static function meteredBy(PlanLimit $limit): array
    {
        return array_values(array_filter(self::cases(), static fn (self $feature): bool => $feature->planLimit() === $limit || $feature->runLimit() === $limit));
    }
}
