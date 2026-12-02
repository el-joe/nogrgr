<?php

namespace App\Modules\Ai\Services\PriceFinder;

use App\Modules\Ai\Support\OpenAiCompatibleClient;
use App\Modules\Catalog\DTOs\Vendor\StoreProductView;
use Throwable;

/**
 * Step 1 of the price finder: what exactly is this product? Title (English when the
 * product has one), manufacturer, model / part number and GTIN read from the product's own
 * data. When that is too weak to search reliably, one vision pass on the main image names
 * the brand, model and product type.
 */
final class ProductIdentifier
{
    public const SCHEMA = [
        'type' => 'object',
        'additionalProperties' => false,
        'required' => ['brand', 'model', 'product_type'],
        'properties' => [
            'brand' => ['type' => ['string', 'null']],
            'model' => ['type' => ['string', 'null']],
            'product_type' => ['type' => ['string', 'null']],
        ],
    ];

    /**
     * @return array{title: string, brand: string|null, model: string|null, gtin: string|null, query: string, vision: bool}
     */
    public static function fromProduct(StoreProductView $view): array
    {
        $central = $view->central;
        $title = trim((string) ($central?->getTranslation('name', 'en', false) ?: $view->name));
        $brand = self::clean($central?->factory);
        $sku = self::clean($view->sku);
        $haystack = implode(' ', array_filter([$sku, $title, strip_tags((string) $view->summary)]));

        $gtin = preg_match('/(?<!\d)(\d{8}|\d{12,14})(?!\d)/', $haystack, $match) === 1 && self::validGtin($match[1]) ? $match[1] : null;
        // A model / part number: a token mixing letters and digits (e.g. "WH-1000XM5", "SM-S921B").
        $model = preg_match('/\b(?=[A-Z0-9-]*\d)(?=[A-Z0-9-]*[A-Z])[A-Z0-9]{2,}(?:-[A-Z0-9]+)*\b/', strtoupper($title), $match) === 1 ? $match[0] : null;

        return self::withQuery(['title' => mb_substr($title, 0, 200), 'brand' => $brand, 'model' => $model, 'gtin' => $gtin, 'query' => '', 'vision' => false]);
    }

    /**
     * Too little to search on: no GTIN, no model, and no brand or a very short title.
     *
     * @param  array{title: string, brand: string|null, model: string|null, gtin: string|null, query: string, vision: bool}  $identity
     */
    public static function isWeak(array $identity): bool
    {
        if ($identity['gtin'] !== null || $identity['model'] !== null) {
            return false;
        }

        return $identity['brand'] === null || str_word_count($identity['title']) < 3;
    }

    /**
     * Vision pass on the main image (Responses API, structured output). A failed pass keeps
     * the identity as it was — the search still runs on the title.
     *
     * @param  array{title: string, brand: string|null, model: string|null, gtin: string|null, query: string, vision: bool}  $identity
     * @param  array{binary: string, mime: string}  $image
     * @return array{title: string, brand: string|null, model: string|null, gtin: string|null, query: string, vision: bool}
     */
    public static function withVision(OpenAiCompatibleClient $client, array $identity, array $image): array
    {
        try {
            $answer = $client->responses([[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_text', 'text' => 'This is the main photo of a product an online store sells as "'.$identity['title'].'". Read the brand, the exact model / part number and the product type from the photo (logos, labels, packaging). Use null for anything you cannot see with confidence. Never guess.'],
                    ['type' => 'input_image', 'image_url' => 'data:'.$image['mime'].';base64,'.base64_encode($image['binary']), 'detail' => 'low'],
                ],
            ]], ['text' => ['format' => ['type' => 'json_schema', 'name' => 'product_identity', 'strict' => true, 'schema' => self::SCHEMA]]]);
            $seen = json_decode($answer['text'], true);
        } catch (Throwable) {
            return $identity;
        }

        if (! is_array($seen)) {
            return $identity;
        }

        $identity['brand'] ??= self::clean($seen['brand'] ?? null);
        $identity['model'] ??= self::clean($seen['model'] ?? null);
        $type = self::clean($seen['product_type'] ?? null);

        if ($type !== null && stripos($identity['title'], $type) === false && str_word_count($identity['title']) < 3) {
            $identity['title'] = mb_substr(trim($identity['title'].' '.$type), 0, 200);
        }

        $identity['vision'] = true;

        return self::withQuery($identity);
    }

    /**
     * @param  array{title: string, brand: string|null, model: string|null, gtin: string|null, query: string, vision: bool}  $identity
     * @return array{title: string, brand: string|null, model: string|null, gtin: string|null, query: string, vision: bool}
     */
    private static function withQuery(array $identity): array
    {
        $parts = [$identity['brand'], $identity['title']];

        if ($identity['model'] !== null && stripos($identity['title'], $identity['model']) === false) {
            $parts[] = $identity['model'];
        }

        $identity['query'] = mb_substr(trim(implode(' ', array_filter($parts))), 0, 240);

        return $identity;
    }

    /**
     * GS1 check digit of a GTIN-8 / 12 / 13 / 14.
     */
    public static function validGtin(string $digits): bool
    {
        if (preg_match('/^(\d{8}|\d{12,14})$/', $digits) !== 1) {
            return false;
        }

        $sum = 0;

        foreach (array_reverse(str_split(substr($digits, 0, -1))) as $index => $digit) {
            $sum += (int) $digit * ($index % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) substr($digits, -1);
    }

    private static function clean(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' || in_array(strtolower($value), ['null', 'unknown', 'n/a', 'none'], true) ? null : mb_substr($value, 0, 120);
    }
}
