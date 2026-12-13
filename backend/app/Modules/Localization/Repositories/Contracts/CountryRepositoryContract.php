<?php

namespace App\Modules\Localization\Repositories\Contracts;

use App\Modules\Localization\Models\Country;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends RepositoryContract<Country>
 */
interface CountryRepositoryContract extends RepositoryContract
{
    public function findByIso2(string $iso2): ?Country;

    public function findActive(int $id): ?Country;

    /**
     * Countries whose default currency is the given ISO 4217 code.
     */
    public function countUsingCurrency(string $code): int;

    /**
     * id => "flag name" pairs for selects, by localized name: every country (admin lists)
     * or only the enabled ones (anything a vendor, store or visitor picks from).
     *
     * @return array<int, string>
     */
    public function options(bool $activeOnly = false): array;

    /**
     * Active countries, optionally limited to the given ids.
     *
     * @param  list<int>|null  $ids
     * @return Collection<int, Country>
     */
    public function active(?array $ids = null): Collection;

    /**
     * Store setup quick picks, row-locked for the rest of the transaction, by position (then id).
     *
     * @return array<int, int|null> id => current quick_pick_order
     */
    public function lockQuickPicks(): array;

    /**
     * Row-locks one country for the rest of the transaction.
     */
    public function lockCountry(int $id): void;

    /**
     * Writes positions 1..N for the given ids in that order, touching only the rows that change.
     *
     * @param  list<int>  $orderedIds
     * @param  array<int, int|null>  $current  id => current position (from lockQuickPicks)
     */
    public function writeQuickPickOrder(array $orderedIds, array $current): void;

    /**
     * @return array<string, int> iso2 => id
     */
    public function idsByIso2(): array;

    /**
     * Insert or update seed rows (`is_active` is only set on insert) (`name` already JSON encoded).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function upsertMany(array $rows): int;
}
