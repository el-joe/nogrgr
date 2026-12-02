<?php

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiProvider;
use App\Modules\Ai\Services\PriceFinder\PriceFinderService;
use App\Modules\Ai\Services\PriceFinder\PriceListingValidator;
use App\Modules\Ai\Services\PriceFinder\PriceMath;
use App\Modules\Ai\Services\PriceFinder\PriceSuggestion;
use App\Modules\Ai\Services\PriceFinder\ProductIdentifier;
use App\Modules\Ai\Services\Providers\AiCapabilityMap;

/*
| AI price finder (decision #187): the PHP side that decides which listings count and what
| is reported. Pure functions — no database, no HTTP.
*/

function listing(array $overrides = []): array
{
    return $overrides + [
        'source' => 'Shop', 'url' => 'https://shop.example/p/1', 'title' => 'Item', 'price' => 100.0, 'currency' => 'USD',
        'condition' => 'new', 'in_stock' => true, 'is_same_product' => true, 'match_confidence' => 0.9,
    ];
}

it('computes median and quartiles on minor units', function (): void {
    expect(PriceMath::median([]))->toBeNull()
        ->and(PriceMath::median([500]))->toBe(500)
        ->and(PriceMath::median([100, 300]))->toBe(200)
        ->and(PriceMath::median([300, 100, 200]))->toBe(200)
        ->and(PriceMath::quantile([100, 200, 300, 400], 0.25))->toBe(175)
        ->and(PriceMath::quantile([100, 200, 300, 400], 0.75))->toBe(325)
        ->and(PriceMath::summary([900, 100, 500]))->toBe(['min' => 100, 'median' => 500, 'max' => 900]);
});

it('only fences outliers on samples of four or more', function (): void {
    expect(PriceMath::outlierBounds([100, 200, 9000]))->toBeNull()
        // Q1 175, Q3 325, IQR 150 → fence 225.
        ->and(PriceMath::outlierBounds([100, 200, 300, 400]))->toBe([-50, 550]);
});

it('converts to USD with the platform rate and keeps the cheapest-first order', function (): void {
    $result = PriceListingValidator::validate([
        listing(['url' => 'https://b.example/x', 'price' => 375.0, 'currency' => 'SAR']),
        listing(['url' => 'https://a.example/x', 'price' => 80.0]),
    ], ['USD' => 1.0, 'SAR' => 3.75], 0.6);

    expect(array_column($result['kept'], 'price_minor'))->toBe([8000, 10000])
        ->and($result['kept'][1]['original_price'])->toBe(375.0)
        ->and($result['rejected'])->toBe([]);
});

it('drops non-matching, low-confidence, used, malformed, untrusted, uncited and unknown-currency listings', function (): void {
    $result = PriceListingValidator::validate([
        listing(['url' => 'https://www.noon.com/p/1']),
        listing(['url' => 'https://www.noon.com/p/2', 'is_same_product' => false]),
        listing(['url' => 'https://www.amazon.sa/p/3', 'match_confidence' => 0.59]),
        listing(['url' => 'https://www.amazon.sa/p/4', 'condition' => 'used']),
        listing(['url' => 'https://www.amazon.sa/p/5', 'condition' => 'refurbished']),
        listing(['url' => 'ftp://noon.com/p/6']),
        listing(['url' => 'https://www.noon.com/p/7', 'price' => 0]),
        listing(['url' => 'https://other.example/p/8']),
        listing(['url' => 'https://jarir.com/p/9']),
        listing(['url' => 'https://www.amazon.sa/p/10', 'currency' => 'XXX']),
        'not a row',
    ], ['USD' => 1.0], 0.6, ['noon.com', 'amazon.sa', 'jarir.com'], ['noon.com', 'amazon.sa']);

    expect($result['kept'])->toHaveCount(1)
        ->and($result['kept'][0]['url'])->toBe('https://www.noon.com/p/1')
        ->and($result['rejected'])->toBe(['invalid' => 3, 'no_match' => 1, 'low_confidence' => 1, 'used' => 2, 'untrusted' => 1, 'uncited' => 1, 'currency' => 1]);
});

it('keeps one listing per retailer: the most confident, then the cheapest', function (): void {
    $result = PriceListingValidator::validate([
        listing(['url' => 'https://www.noon.com/p/1', 'price' => 120.0, 'match_confidence' => 0.7]),
        listing(['url' => 'https://noon.com/p/2', 'price' => 150.0, 'match_confidence' => 0.95]),
        listing(['url' => 'https://noon.com/p/3', 'price' => 140.0, 'match_confidence' => 0.95]),
    ], ['USD' => 1.0], 0.6);

    expect($result['kept'])->toHaveCount(1)
        ->and($result['kept'][0]['price_minor'])->toBe(14000)
        ->and($result['rejected'])->toBe(['duplicate' => 2]);
});

it('removes IQR outliers before the statistics', function (): void {
    $rows = [];

    foreach ([100, 104, 98, 102, 101, 990] as $index => $price) {
        $rows[] = listing(['url' => 'https://shop'.$index.'.example/p', 'price' => (float) $price]);
    }

    $result = PriceListingValidator::validate($rows, ['USD' => 1.0], 0.6);
    $prices = array_column($result['kept'], 'price_minor');

    expect($prices)->toBe([9800, 10000, 10100, 10200, 10400])
        ->and($result['rejected'])->toBe(['outlier' => 1])
        ->and(PriceMath::summary($prices))->toBe(['min' => 9800, 'median' => 10100, 'max' => 10400]);
});

it('matches trusted domains and their subdomains only', function (): void {
    expect(PriceListingValidator::trusted('noon.com', ['noon.com']))->toBeTrue()
        ->and(PriceListingValidator::trusted('m.noon.com', ['www.noon.com']))->toBeTrue()
        ->and(PriceListingValidator::trusted('notnoon.com', ['noon.com']))->toBeFalse()
        ->and(PriceListingValidator::host('https://WWW.Noon.com/x'))->toBe('noon.com')
        ->and(PriceListingValidator::host('javascript:alert(1)'))->toBeNull();
});

it('suggests a price from the vendor rule price and the market', function (?int $rule, ?int $floor, array $expected): void {
    expect(PriceSuggestion::suggest($rule, $floor, 9000, 10000, 12000))->toBe($expected);
})->with([
    'inside the range keeps the rule price' => [11000, 8000, ['suggested' => 11000, 'basis' => PriceSuggestion::YOUR_MARKUP]],
    'below the cheapest source → median' => [8500, 8000, ['suggested' => 10000, 'basis' => PriceSuggestion::ROOM_TO_RAISE]],
    'above the dearest source → median' => [15000, 8000, ['suggested' => 10000, 'basis' => PriceSuggestion::MARKET_MEDIAN]],
    'above the range but the median is below cost → break-even' => [15000, 10500, ['suggested' => 10500, 'basis' => PriceSuggestion::COST_FLOOR]],
    'no rule price → median' => [null, null, ['suggested' => 10000, 'basis' => PriceSuggestion::MARKET_MEDIAN]],
]);

it('suggests nothing without market data', function (): void {
    expect(PriceSuggestion::suggest(10000, 8000, null, null, null))->toBe(['suggested' => null, 'basis' => null]);
});

it('validates GTIN check digits', function (): void {
    expect(ProductIdentifier::validGtin('4006381333931'))->toBeTrue()
        ->and(ProductIdentifier::validGtin('4006381333932'))->toBeFalse()
        ->and(ProductIdentifier::validGtin('036000291452'))->toBeTrue()
        ->and(ProductIdentifier::validGtin('12345'))->toBeFalse();
});

it('reads the listings of a recorded Responses answer', function (): void {
    $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/Ai/price-finder-response.json')), true);
    $text = $fixture['output'][1]['content'][0]['text'];
    $listings = PriceFinderService::listings($text);
    $result = PriceListingValidator::validate($listings, ['USD' => 1.0, 'SAR' => 3.75], 0.6, ['amazon.sa', 'noon.com', 'jarir.com', 'extra.com'], ['amazon.sa', 'noon.com', 'extra.com', 'jarir.com', 'm.noon.com']);

    expect($listings)->toHaveCount(10)
        ->and(array_column($result['kept'], 'price_minor'))->toBe([39973, 41307, 42640, 43333])
        ->and($result['rejected'])->toBe(['invalid' => 1, 'no_match' => 1, 'low_confidence' => 1, 'used' => 1, 'untrusted' => 1, 'duplicate' => 1]);
});

it('keeps the approved capability matrix', function (): void {
    $openAiOnly = [AiAction::SocialImage, AiAction::AdImages, AiAction::AdVoiceOver, AiAction::AiLogo, AiAction::PriceFinder, AiAction::ImageSearch];

    foreach (AiAction::cases() as $action) {
        expect(AiCapabilityMap::supports($action, AiProvider::OpenAi))->toBeTrue()
            ->and(AiCapabilityMap::supports($action, AiProvider::FreeLlmApi))->toBe(! in_array($action, $openAiOnly, true));
    }

    expect(AiCapabilityMap::reason(AiAction::PriceFinder, AiProvider::FreeLlmApi))->not->toBeNull()
        ->and(AiCapabilityMap::options(AiAction::AiLogo))->toHaveKeys(['openai'])->not->toHaveKey('freellmapi');
});
