<?php

namespace App\Modules\Ai\DTOs\Worker;

use App\Shared\DTOs\BaseDTO;

/**
 * Answer of the worker's /v1/price-search: the candidate offers, the queries it ran and
 * the pages it actually opened (robots.txt allowing).
 */
final class PriceSearchResultData extends BaseDTO
{
    /**
     * @param  list<PriceOfferData>  $offers
     * @param  list<string>  $queries
     * @param  list<string>  $fetched
     */
    public function __construct(
        public readonly array $offers,
        public readonly array $queries = [],
        public readonly array $fetched = [],
        public readonly int $skippedByRobots = 0,
    ) {}

    /**
     * @param  array<string, mixed>  $json
     */
    public static function fromResponse(array $json): self
    {
        $offers = [];

        foreach ((array) ($json['offers'] ?? []) as $row) {
            $offer = is_array($row) ? PriceOfferData::fromWorker($row) : null;

            if ($offer !== null) {
                $offers[] = $offer;
            }
        }

        return new self(
            $offers,
            array_values(array_filter((array) ($json['queries'] ?? []), 'is_string')),
            array_values(array_filter((array) ($json['fetched'] ?? []), 'is_string')),
            (int) ($json['skipped_robots'] ?? 0),
        );
    }
}
