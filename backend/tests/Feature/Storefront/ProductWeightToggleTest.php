<?php

use App\Modules\Commerce\Support\ProductWeight;
use App\Modules\Storefront\DTOs\Catalog\IndexEntry;
use App\Modules\Storefront\Services\Catalog\ProductCards;
use App\Modules\Storefront\Services\Catalog\ProductIndex;

require_once __DIR__.'/../Commerce/StoreApiHelpers.php';

/*
| Decision #180: Admin › Settings › Platform › Commerce › "Show product weight" hides the
| product weight at the data source (cards, cart lines, Store API); default on.
*/

it('is on by default and reads the platform setting', function (): void {
    expect(ProductWeight::shown())->toBeTrue();

    config(['commerce.show_product_weight' => false]);
    expect(ProductWeight::shown())->toBeFalse();

    config(['commerce.show_product_weight' => '1']);
    expect(ProductWeight::shown())->toBeTrue();
});

it('drops the card weight label when the platform hides weights', function (): void {
    $shop = shopSetup();

    $labels = fn (): array => $shop->tenant->run(function (): array {
        app()->forgetScopedInstances();
        $index = app(ProductIndex::class);
        $entries = array_values(array_filter($index->entriesFor($index->ids()), static fn (IndexEntry $entry): bool => $entry->weightGrams !== null));

        return array_map(static fn ($card): ?string => $card->weight, app(ProductCards::class)->make($entries));
    });

    $shown = $labels();
    config(['commerce.show_product_weight' => false]);
    $hidden = $labels();

    expect($hidden)->toHaveCount(count($shown))
        ->and(array_filter($hidden))->toBe([])
        ->and(array_filter($shown))->toHaveCount(count($shown));
});
