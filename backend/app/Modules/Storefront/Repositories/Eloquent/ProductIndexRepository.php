<?php

namespace App\Modules\Storefront\Repositories\Eloquent;

use App\Modules\Storefront\Models\ProductIndexRow;
use App\Modules\Storefront\Repositories\Contracts\ProductIndexRepositoryContract;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class ProductIndexRepository implements ProductIndexRepositoryContract
{
    private const TABLE = 'storefront_product_index';

    /**
     * Connections whose database has the table (a store not migrated yet reads an empty index).
     *
     * @var array<string, true>
     */
    private static array $exists = [];

    public function replace(array $storeProductIds, array $rows): void
    {
        $connection = $this->query()->getConnection();

        $connection->transaction(function () use ($storeProductIds, $rows): void {
            $this->query()->whereIn('store_product_id', $storeProductIds)->delete();

            foreach (array_chunk($rows, 200) as $chunk) {
                $this->query()->insert($chunk);
            }
        });
    }

    public function listing(int $countryId, int $visibilityCountryId, string $now): ?Builder
    {
        if (! $this->tableExists()) {
            return null;
        }

        // Inlined (it appears five times); only a Y-m-d H:i:s timestamp is accepted.
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $now) !== 1) {
            throw new InvalidArgumentException('Invalid timestamp.');
        }

        $live = "(flash_starts_at <= '{$now}' AND flash_ends_at >= '{$now}')";
        $inner = $this->query()->selectRaw("*, IF({$live}, flash_price, price) AS eff_price, IF({$live}, flash_regular, regular) AS eff_regular, IF({$live}, flash_compare, compare) AS eff_compare, IF({$live}, flash_discount, discount) AS eff_discount, COALESCE({$live}, 0) AS flash_live");

        return $this->query()->newQuery()->fromSub($this->visible($inner, $countryId, $visibilityCountryId), 'i');
    }

    public function categoryIds(int $countryId, int $visibilityCountryId): array
    {
        if (! $this->tableExists()) {
            return [];
        }

        // JSON_TABLE must read the base table (MySQL rejects it over the derived listing table).
        return $this->visible($this->query()->from(self::TABLE, 'i'), $countryId, $visibilityCountryId)
            ->crossJoin(DB::raw("JSON_TABLE(i.category_ids, '\$[*]' COLUMNS (category_id BIGINT PATH '\$')) AS jt"))
            ->distinct()
            ->pluck('jt.category_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function dueFlashIds(string $now): array
    {
        return $this->ids($this->query()->where('flash_boundary_at', '<=', $now));
    }

    public function idsWithFlashKey(string $key): array
    {
        return $this->ids($this->query()->where('flash_key', $key));
    }

    public function idsWithAttribute(int $attributeId): array
    {
        return $this->ids($this->query()->whereRaw('JSON_SEARCH(option_values, \'one\', ?) IS NOT NULL', [$attributeId.':%']));
    }

    public function pruneInactive(): int
    {
        return $this->query()
            ->whereNotExists(static fn (Builder $query) => $query->selectRaw('1')->from('store_products')
                ->whereColumn('store_products.id', self::TABLE.'.store_product_id')
                ->where('store_products.is_active', true))
            ->delete();
    }

    /**
     * Rows of the country that a visitor of $visibilityCountryId may see (own products limited to some countries).
     */
    private function visible(Builder $query, int $countryId, int $visibilityCountryId): Builder
    {
        return $query->where('country_id', $countryId)
            ->where(static fn (Builder $where) => $where->whereNull('visible_country_ids')->orWhereRaw('JSON_CONTAINS(visible_country_ids, CAST(? AS JSON))', [(string) $visibilityCountryId]));
    }

    /**
     * @return list<int>
     */
    private function ids(Builder $query): array
    {
        return $query->distinct()->pluck('store_product_id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    private function query(): Builder
    {
        return ProductIndexRow::query()->toBase();
    }

    private function tableExists(): bool
    {
        $connection = (new ProductIndexRow)->getConnection();
        $key = $connection->getName().':'.$connection->getDatabaseName();

        if (isset(self::$exists[$key])) {
            return true;
        }

        // Only a found table is remembered: a store migrated later is seen without a restart.
        if (! Schema::connection($connection->getName())->hasTable(self::TABLE)) {
            return false;
        }

        return self::$exists[$key] = true;
    }
}
