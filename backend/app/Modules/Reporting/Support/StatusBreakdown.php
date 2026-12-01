<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Commerce\Enums\OrderStatus;

/**
 * Share of placed orders per order status (dashboard "Status Mix" and the Order analytics
 * "Status" table, Figma 12:11267 / 12:16223), largest first:
 *   percent = count / Σ counts × 100 (1 decimal; 0 when there are no orders).
 * Zero rows are dropped; tones follow the Figma legend (paid green, processing blue,
 * cancelled red, anything else amber).
 */
final class StatusBreakdown
{
    /** Status => chart tone. */
    public const TONES = [
        'paid' => 'success',
        'completed' => 'success',
        'delivered' => 'success',
        'processing' => 'info',
        'shipped' => 'brand',
        'cancelled' => 'danger',
        'refunded' => 'muted',
        'returned' => 'muted',
    ];

    /**
     * @param  array<string, int>  $counts  status => orders
     * @return array{rows: list<array{key: string, label: string, count: int, display: string, percent: float, percent_label: string, tone: string}>, total: int}
     */
    public static function of(array $counts): array
    {
        $counts = array_filter($counts, static fn (int $count): bool => $count > 0);
        arsort($counts);
        $total = array_sum($counts);
        $rows = [];

        foreach ($counts as $status => $count) {
            $percent = ReportMath::percent($count, $total);
            $rows[] = [
                'key' => (string) $status,
                'label' => OrderStatus::tryFrom((string) $status)?->label() ?? (string) $status,
                'count' => $count,
                'display' => ReportFormat::number($count),
                'percent' => $percent,
                'percent_label' => ReportFormat::percent($percent),
                'tone' => self::TONES[$status] ?? 'warning',
            ];
        }

        return ['rows' => $rows, 'total' => $total];
    }
}
