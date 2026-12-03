<?php

namespace App\Modules\Ai\Support;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Models\StoreProductPriceData;
use App\Modules\Ai\Models\StoreProductSocialPost;
use App\Modules\Catalog\Models\StoreProduct;
use Throwable;

/**
 * State of the product card ⋯ menu items and the "Create your Ad" CTA (approved design
 * 338:10186, decision #218): per item the reason it cannot be used right now (permission,
 * provider — decision #187; null = usable) and whether saved posts / price data exist
 * (→ "View / regenerate", "View AI price data"). Never hidden, never a dead click. Saved
 * flags are read once per request for the whole grid (Laravel once()).
 */
final class ProductActionMenu
{
    /**
     * @return array{social: array{reason: string|null, saved: bool}, price: array{reason: string|null, saved: bool}, translate: array{reason: string|null}, ad: array{reason: string|null}, share: array{reason: string|null}}
     */
    public static function state(StoreProduct $product): array
    {
        $staff = auth('vendor')->user();
        $permission = $product->isOwn() ? 'catalog.own-products' : 'catalog.products';
        $noManage = $staff?->can($permission.'.manage') ? null : (string) __('ai::actions.menu.no_permission');
        $noAds = $staff?->can('marketing.ads.manage') ? null : (string) __('ai::actions.menu.no_ads_permission');
        $saved = self::saved();

        return [
            'social' => ['reason' => $noManage ?? AiActions::reason(AiAction::SocialCaption), 'saved' => isset($saved['social'][$product->id])],
            'price' => ['reason' => $noManage ?? AiActions::reason(...AiActions::priceFinder()), 'saved' => isset($saved['price'][$product->id])],
            'translate' => ['reason' => $noManage],
            'ad' => ['reason' => $noAds ?? AiActions::reason(...AiActions::videoAd())],
            'share' => ['reason' => $staff?->can($permission.'.view') ? null : (string) __('ai::actions.menu.no_permission')],
        ];
    }

    /**
     * Whether the item opens its modal: always, unless the staff member lacks the
     * permission. A provider that cannot run opens the modal in its "disabled with reason"
     * state (approved frames 341:11658 / 342:11977 / 346:13295) — saved results and History
     * stay readable there; the reason is also the item tooltip.
     */
    public static function opens(array $item): bool
    {
        return ($item['reason'] ?? null) !== (string) __('ai::actions.menu.no_permission');
    }

    /**
     * @return array{social: array<int, true>, price: array<int, true>}
     */
    private static function saved(): array
    {
        // once(): memoised for the request (flushed between requests and tests).
        return once(static function (): array {
            try {
                return [
                    'social' => array_fill_keys(StoreProductSocialPost::query()->whereNotNull('generated_at')->distinct()->pluck('store_product_id')->map(static fn ($id): int => (int) $id)->all(), true),
                    'price' => array_fill_keys(StoreProductPriceData::query()->whereNotNull('fetched_at')->distinct()->pluck('store_product_id')->map(static fn ($id): int => (int) $id)->all(), true),
                ];
            } catch (Throwable $exception) {
                report($exception);

                return ['social' => [], 'price' => []];
            }
        });
    }
}
