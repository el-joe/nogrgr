<?php

use App\Modules\Ai\DTOs\Worker\PriceOfferData;
use App\Modules\Ai\Services\PriceFinder\PriceFinderService;

/*
| Scraper price path (decision #215): the LLM only judges candidates; price, currency,
| URL and title come from the scraped offer, page condition / availability beat the
| model's guess, and an unjudged candidate counts as "not the same product".
*/

function scrapedOffer(array $row): PriceOfferData
{
    return PriceOfferData::fromWorker($row + ['store' => 'shop.test', 'title' => 'Phone X 128GB', 'price' => 100, 'currency' => 'SAR', 'url' => 'https://shop.test/p/1']);
}

it('builds listings from the scraped candidates and the model judgement only', function (): void {
    $offers = [
        scrapedOffer(['price' => 3749.5, 'availability' => 'https://schema.org/OutOfStock', 'condition' => 'https://schema.org/RefurbishedCondition']),
        scrapedOffer(['url' => 'https://other.test/p/2', 'price' => 3800]),
    ];

    $listings = PriceFinderService::matchedListings(['matches' => [
        ['candidate' => 0, 'is_same_product' => true, 'match_confidence' => 0.9, 'condition' => 'new', 'in_stock' => true, 'price' => 1],
        ['candidate' => 9, 'is_same_product' => true, 'match_confidence' => 1],
    ]], $offers);

    expect($listings)->toHaveCount(2)
        ->and($listings[0])->toMatchArray(['price' => 3749.5, 'currency' => 'SAR', 'url' => 'https://shop.test/p/1', 'condition' => 'refurbished', 'in_stock' => false, 'is_same_product' => true, 'match_confidence' => 0.9])
        ->and($listings[1])->toMatchArray(['url' => 'https://other.test/p/2', 'is_same_product' => false, 'match_confidence' => 0.0]);
});

it('drops scraped rows that are not usable offers', function (): void {
    expect(PriceOfferData::fromWorker(['url' => 'ftp://x', 'price' => 10, 'currency' => 'SAR']))->toBeNull()
        ->and(PriceOfferData::fromWorker(['url' => 'https://x.test', 'price' => 0, 'currency' => 'SAR']))->toBeNull()
        ->and(PriceOfferData::fromWorker(['url' => 'https://x.test', 'price' => 10, 'currency' => 'riyal']))->toBeNull()
        ->and(PriceOfferData::fromWorker(['url' => 'https://x.test', 'price' => '10.5', 'currency' => 'sar'])?->currency)->toBe('SAR');
});
