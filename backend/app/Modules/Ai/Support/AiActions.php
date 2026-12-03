<?php

namespace App\Modules\Ai\Support;

use App\Modules\Ai\DTOs\AiAvailability;
use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Services\Providers\AiClientFactory;

/**
 * Static shortcut to AiClientFactory::availability() for views and guards: can these AI
 * actions run now, and if not, the sentence shown on the disabled button (decision #187).
 */
final class AiActions
{
    public static function available(AiAction ...$actions): bool
    {
        return self::unavailable(...$actions) === null;
    }

    /**
     * First action of the list that cannot run (null = all can).
     */
    public static function unavailable(AiAction ...$actions): ?AiAvailability
    {
        return app(AiClientFactory::class)->firstUnavailable(...$actions);
    }

    /**
     * Reason shown on a disabled button (null = available).
     */
    public static function reason(AiAction ...$actions): ?string
    {
        return self::unavailable(...$actions)?->reason;
    }

    /**
     * Actions a video ad cannot be made without: the script and the scene images (the
     * voice-over is optional — VideoAdGenerator leaves it out when its provider is unavailable).
     *
     * @return list<AiAction>
     */
    public static function videoAd(): array
    {
        return [AiAction::AdScript, AiAction::AdImages];
    }

    /**
     * Actions "Fetch AI price data" needs (decision #215): the search source, plus the
     * match & validate LLM when the source is the Python scraper (OpenAI web search
     * searches and matches in one call).
     *
     * @return list<AiAction>
     */
    public static function priceFinder(): array
    {
        return app(AiClientFactory::class)->usesWorker(AiAction::PriceSearch)
            ? [AiAction::PriceSearch, AiAction::PriceFinder]
            : [AiAction::PriceSearch];
    }
}
