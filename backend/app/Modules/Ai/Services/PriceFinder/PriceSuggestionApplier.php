<?php

namespace App\Modules\Ai\Services\PriceFinder;

use App\Modules\Ai\Models\StoreProductPriceData;
use App\Modules\Ai\Repositories\Contracts\StoreProductPriceDataRepositoryContract;
use App\Modules\Catalog\DTOs\Vendor\PriceListData;
use App\Modules\Catalog\DTOs\Vendor\PriceListRow;
use App\Modules\Catalog\DTOs\Vendor\PriceListSection;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\StorePriceListService;
use App\Modules\Commerce\Enums\ProfitType;
use App\Shared\Money\Money;
use App\Shared\Services\BaseService;
use DomainException;

/**
 * "Apply to price list" of Fetch AI price data (decision #218). For every chosen country
 * with a saved suggested customer price, the product row of the price list (#206) gets a
 * FIXED profit so that cost + profit + fixed shipping reaches the suggestion (never below
 * zero profit). Nothing is priced here: the current and the new rows both come from
 * StorePriceListService::sections() (Commerce\Pricing, ORDER_FORMULAS §1) and the save goes
 * through StorePriceListService::save() — the same path as the price list modal.
 * Variant rows the vendor set keep winning by the #206 precedence; store-own products have
 * no price list (their sell price lives in the own-product form).
 */
class PriceSuggestionApplier extends BaseService
{
    public function __construct(
        private readonly StoreProductPriceDataRepositoryContract $prices,
        private readonly StorePriceListService $priceList,
    ) {}

    /**
     * Old → new customer price and profit per country (the confirm step).
     *
     * @param  list<int>|null  $countryIds  null = every country with a suggestion
     * @return array{rows: list<array<string, mixed>>, pricing: array<string, array<string, array{profit_type: string, profit_value: string}>>}
     *
     * @throws DomainException
     */
    public function plan(StoreProduct $product, ?array $countryIds = null): array
    {
        if ($product->isOwn()) {
            throw new DomainException((string) __('ai::actions.price.apply_own'));
        }

        $current = $this->productSection($this->priceList->sections($product));

        if ($current === null) {
            throw new DomainException((string) __('ai::actions.price.apply_none'));
        }

        $suggestions = $this->prices->allForProduct($product->id)
            ->filter(static fn (StoreProductPriceData $row): bool => $row->hasResult() && $row->suggested_minor !== null)
            ->filter(static fn (StoreProductPriceData $row): bool => $countryIds === null || in_array($row->country_id, $countryIds, true))
            ->keyBy('country_id');

        $pricing = [];
        $before = [];

        foreach ($current->rows as $row) {
            /** @var PriceListRow $row */
            $suggestion = $row->countryId !== null ? $suggestions->get($row->countryId) : null;

            if (! $suggestion instanceof StoreProductPriceData) {
                continue;
            }

            $profit = Money::ofMinor((int) $suggestion->suggested_minor)->subtract($row->unit->cost, $row->unit->fixedShipping)->max(Money::zero());
            $pricing['product'][(string) $row->countryId] = ['profit_type' => ProfitType::Fixed->value, 'profit_value' => $profit->toDecimal()];
            $before[$row->countryId] = $row;
        }

        if ($pricing === []) {
            throw new DomainException((string) __('ai::actions.price.apply_none'));
        }

        $after = $this->productSection($this->priceList->sections($product, $pricing));
        $rows = [];

        foreach ($after?->rows ?? [] as $row) {
            $old = $row->countryId !== null ? ($before[$row->countryId] ?? null) : null;

            if (! $old instanceof PriceListRow) {
                continue;
            }

            $change = $row->unit->profitAmount->subtract($old->unit->profitAmount);
            $rows[] = [
                'country_id' => $row->countryId,
                'country' => $row->countryName,
                'iso2' => $row->iso2,
                'old_customer' => $old->unit->displayPrice()->format(),
                'new_customer' => $row->unit->displayPrice()->format(),
                'old_profit' => $old->unit->profitAmount->format(),
                'new_profit' => $row->unit->profitAmount->format(),
                'profit_change' => ($change->isNegative() ? '−' : '+').$change->abs()->format(),
                'profit_down' => $change->isNegative(),
                'suggested' => Money::ofMinor((int) $suggestions->get($row->countryId)?->suggested_minor)->format(),
            ];
        }

        return ['rows' => $rows, 'pricing' => $pricing];
    }

    /**
     * Writes the planned rows; returns how many countries were updated.
     *
     * @param  list<int>|null  $countryIds
     *
     * @throws DomainException
     */
    public function apply(StoreProduct $product, ?array $countryIds = null): int
    {
        $plan = $this->plan($product, $countryIds);
        $this->priceList->save($product, new PriceListData($plan['pricing']));

        return count($plan['rows']);
    }

    /**
     * @param  list<PriceListSection>  $sections
     */
    private function productSection(array $sections): ?PriceListSection
    {
        foreach ($sections as $section) {
            if (! $section->isVariant) {
                return $section;
            }
        }

        return null;
    }
}
