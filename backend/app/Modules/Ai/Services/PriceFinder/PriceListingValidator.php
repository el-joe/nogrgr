<?php

namespace App\Modules\Ai\Services\PriceFinder;

use App\Modules\Ai\Enums\ListingCondition;

/**
 * Step 3 of the price finder (decision #185): the model's listings are never trusted as
 * they come. In PHP: drop listings that are not the same product, below the confidence
 * threshold, used / refurbished, malformed, from a retailer outside the country's trusted
 * list, not among the pages the search tool actually opened (invented links), in a currency
 * the platform has no rate for, or duplicates of a retailer; convert to
 * USD with the platform rates; then remove price outliers (1.5 × IQR). Pure — no I/O.
 */
final class PriceListingValidator
{
    /** Sanity band of a listing price (USD minor units). */
    public const MIN_MINOR = 50;

    public const MAX_MINOR = 100_000_000;

    /**
     * @param  list<mixed>  $listings  raw rows of the model's JSON answer
     * @param  array<string, float>  $rates  currency code => units per 1 USD (USD => 1.0)
     * @param  list<string>  $trustedDomains  empty = any https retailer
     * @param  list<string>  $citedHosts  hosts the search tool consulted; empty = not reported, no check
     * @return array{kept: list<array{source: string, url: string, title: string, price_minor: int, original_price: float, currency: string, condition: string, in_stock: bool|null, confidence: float}>, rejected: array<string, int>}
     */
    public static function validate(array $listings, array $rates, float $minConfidence, array $trustedDomains = [], array $citedHosts = [], int $max = 12): array
    {
        $rejected = ['invalid' => 0, 'no_match' => 0, 'low_confidence' => 0, 'used' => 0, 'untrusted' => 0, 'uncited' => 0, 'currency' => 0, 'duplicate' => 0, 'outlier' => 0];
        $byHost = [];

        foreach ($listings as $row) {
            if (! is_array($row)) {
                $rejected['invalid']++;

                continue;
            }

            $url = trim((string) ($row['url'] ?? ''));
            $host = self::host($url);
            $price = is_numeric($row['price'] ?? null) ? (float) $row['price'] : 0.0;
            $currency = strtoupper(trim((string) ($row['currency'] ?? '')));
            $confidence = is_numeric($row['match_confidence'] ?? null) ? (float) $row['match_confidence'] : 0.0;
            $condition = ListingCondition::tryFrom(strtolower((string) ($row['condition'] ?? ''))) ?? ListingCondition::Unknown;

            $reason = match (true) {
                $host === null || $price <= 0 || preg_match('/^[A-Z]{3}$/', $currency) !== 1 => 'invalid',
                ($row['is_same_product'] ?? true) === false => 'no_match',
                $confidence < $minConfidence => 'low_confidence',
                in_array($condition, [ListingCondition::Used, ListingCondition::Refurbished], true) => 'used',
                $trustedDomains !== [] && ! self::trusted($host, $trustedDomains) => 'untrusted',
                $citedHosts !== [] && ! self::trusted($host, $citedHosts) && ! self::subdomainOfAny($citedHosts, $host) => 'uncited',
                ! isset($rates[$currency]) || $rates[$currency] <= 0 => 'currency',
                default => null,
            };

            if ($reason === null) {
                $minor = (int) round($price / $rates[$currency] * 100);
                $reason = $minor < self::MIN_MINOR || $minor > self::MAX_MINOR ? 'invalid' : null;
            }

            if ($reason !== null) {
                $rejected[$reason]++;

                continue;
            }

            $listing = [
                'source' => mb_substr(trim((string) ($row['source'] ?? '')) ?: $host, 0, 80),
                'url' => mb_substr($url, 0, 500),
                'title' => mb_substr(trim((string) ($row['title'] ?? '')), 0, 160),
                'price_minor' => $minor,
                'original_price' => round($price, 2),
                'currency' => $currency,
                'condition' => $condition->value,
                'in_stock' => is_bool($row['in_stock'] ?? null) ? $row['in_stock'] : null,
                'confidence' => round(min(1.0, $confidence), 2),
            ];

            // One listing per retailer: the most confident, then the cheapest.
            $current = $byHost[$host] ?? null;

            if ($current !== null) {
                $rejected['duplicate']++;

                if ([$current['confidence'], -$current['price_minor']] >= [$listing['confidence'], -$listing['price_minor']]) {
                    continue;
                }
            }

            $byHost[$host] = $listing;
        }

        $kept = array_values($byHost);
        $bounds = PriceMath::outlierBounds(array_column($kept, 'price_minor'));

        if ($bounds !== null) {
            $inside = array_values(array_filter($kept, static fn (array $listing): bool => $listing['price_minor'] >= $bounds[0] && $listing['price_minor'] <= $bounds[1]));
            $rejected['outlier'] = count($kept) - count($inside);
            $kept = $inside;
        }

        usort($kept, static fn (array $a, array $b): int => $a['price_minor'] <=> $b['price_minor']);

        return ['kept' => array_slice($kept, 0, $max), 'rejected' => array_filter($rejected)];
    }

    /**
     * Lower-case host without "www." of an http(s) URL (null = not a usable link).
     */
    public static function host(string $url): ?string
    {
        if (preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && str_contains($host, '.') ? (string) preg_replace('/^www\./', '', strtolower($host)) : null;
    }

    /**
     * One of the hosts is the given host or a subdomain of it ("m.noon.com" cited, "noon.com" listed).
     *
     * @param  list<string>  $hosts
     */
    private static function subdomainOfAny(array $hosts, string $host): bool
    {
        foreach ($hosts as $candidate) {
            if (str_ends_with((string) $candidate, '.'.$host)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The host is a trusted domain or one of its subdomains.
     *
     * @param  list<string>  $domains
     */
    public static function trusted(string $host, array $domains): bool
    {
        foreach ($domains as $domain) {
            $domain = (string) preg_replace('/^www\./', '', strtolower(trim($domain)));

            if ($domain !== '' && ($host === $domain || str_ends_with($host, '.'.$domain))) {
                return true;
            }
        }

        return false;
    }
}
