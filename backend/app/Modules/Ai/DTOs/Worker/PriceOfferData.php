<?php

namespace App\Modules\Ai\DTOs\Worker;

use App\Shared\DTOs\BaseDTO;

/**
 * One candidate offer found by the worker's price scraper: price and currency as the
 * retailer page (structured data) or the search snippet showed them. A candidate only —
 * the selected LLM decides whether it is the same product, then PriceListingValidator.
 */
final class PriceOfferData extends BaseDTO
{
    public function __construct(
        public readonly string $store,
        public readonly string $title,
        public readonly float $price,
        public readonly string $currency,
        public readonly string $url,
        public readonly string $snippet = '',
        public readonly string $source = 'snippet',
        public readonly ?string $availability = null,
        public readonly ?string $condition = null,
        public readonly ?string $brand = null,
        public readonly ?string $gtin = null,
        public readonly ?string $sku = null,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     */
    public static function fromWorker(array $row): ?self
    {
        $url = (string) ($row['url'] ?? '');
        $price = is_numeric($row['price'] ?? null) ? (float) $row['price'] : 0.0;
        $currency = strtoupper((string) ($row['currency'] ?? ''));

        if (preg_match('#^https?://#i', $url) !== 1 || $price <= 0 || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            return null;
        }

        $text = static fn (mixed $value, int $max): ?string => is_scalar($value) && trim((string) $value) !== '' ? mb_substr(trim((string) $value), 0, $max) : null;

        return new self(
            store: $text($row['store'] ?? null, 80) ?? (string) parse_url($url, PHP_URL_HOST),
            title: $text($row['title'] ?? null, 200) ?? '',
            price: $price,
            currency: $currency,
            url: mb_substr($url, 0, 500),
            snippet: $text($row['snippet'] ?? null, 400) ?? '',
            source: $text($row['source'] ?? null, 20) ?? 'snippet',
            availability: $text($row['availability'] ?? null, 40),
            condition: $text($row['condition'] ?? null, 40),
            brand: $text($row['brand'] ?? null, 80),
            gtin: $text($row['gtin'] ?? null, 20),
            sku: $text($row['sku'] ?? null, 60),
        );
    }
}
