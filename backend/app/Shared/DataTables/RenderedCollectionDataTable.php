<?php

namespace App\Shared\DataTables;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Yajra\DataTables\CollectionDataTable;

/**
 * JSON of a DataTable over plain rows whose cells are Blade partials. The collection engine
 * renders every row before it orders and pages; this orders first (the engine itself, over
 * the rendered cells of the ordered columns only: the values it would compare) and renders
 * just the returned page. Totals, order and JSON are the engine's own.
 */
final class RenderedCollectionDataTable
{
    private const POSITION = '_position';

    /**
     * @param  Collection<int, array<string, mixed>>  $rows  already filtered (the caller owns tabs and search)
     * @param  array<string, Closure(array<string, mixed>): string>  $cells  column => rendered cell
     */
    public static function toJson(Collection $rows, array $cells): JsonResponse
    {
        $request = app('datatables.request');
        $rows = $rows->values();

        for ($index = 0, $count = count($request->columns()); $index < $count; $index++) {
            if ($request->isColumnSearchable($index)) {
                // A column search reads the rendered cells of every row: the engine's own path.
                return self::table($rows, $cells)->toJson();
            }
        }

        if (! $request->isPaginationable()) {
            return self::table($rows, $cells)->toJson();
        }

        $ordered = array_map(static fn (array $order): ?string => $request->columnName((int) $order['column']), $request->orderableColumns());

        if ($ordered !== []) {
            $positioned = $rows->map(static fn (array $row, int $position): array => $row + [self::POSITION => $position]);
            $sorted = self::table($positioned, array_intersect_key($cells, array_flip(array_filter($ordered))))->skipPaging()->toArray()['data'];
            $rows = collect($sorted)->map(static fn (array $row): array => $rows[$row[self::POSITION]]);
        }

        $start = $request->start();
        $length = $request->length() > 0 ? $request->length() : 10;

        return self::table($rows->slice($start, $length)->values(), $cells)
            ->setOffset($start)
            ->setTotalRecords($rows->count())
            ->setFilteredRecords($rows->count())
            ->toJson();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, Closure(array<string, mixed>): string>  $cells
     */
    private static function table(Collection $rows, array $cells): CollectionDataTable
    {
        $table = CollectionDataTable::create($rows->all())->filter(static fn (): null => null)->rawColumns(array_keys($cells));
        $first = $rows->first() ?? [];

        foreach ($cells as $column => $cell) {
            array_key_exists($column, $first) ? $table->editColumn($column, $cell) : $table->addColumn($column, $cell);
        }

        return $table;
    }
}
