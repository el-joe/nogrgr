<?php

namespace App\Modules\Ai\Services\PriceFinder;

/**
 * Statistics of the price finder on USD minor units (integers only, no floats in results).
 */
final class PriceMath
{
    /** Tukey fence: values further than 1.5 × IQR from the quartiles are outliers. */
    public const IQR_FACTOR = 1.5;

    /** Outliers are only removed from samples of at least this size. */
    public const MIN_SAMPLE_FOR_OUTLIERS = 4;

    /**
     * @param  list<int>  $values
     */
    public static function median(array $values): ?int
    {
        return self::quantile($values, 0.5);
    }

    /**
     * Linear-interpolated quantile (the common "inclusive" method), rounded to a minor unit.
     *
     * @param  list<int>  $values
     */
    public static function quantile(array $values, float $q): ?int
    {
        $count = count($values);

        if ($count === 0) {
            return null;
        }

        sort($values);
        $position = ($count - 1) * $q;
        $lower = (int) floor($position);
        $upper = (int) ceil($position);

        return (int) round($values[$lower] + ($values[$upper] - $values[$lower]) * ($position - $lower));
    }

    /**
     * Inclusive [low, high] band outside which a price is an outlier; null for small samples.
     *
     * @param  list<int>  $values
     * @return array{0: int, 1: int}|null
     */
    public static function outlierBounds(array $values): ?array
    {
        if (count($values) < self::MIN_SAMPLE_FOR_OUTLIERS) {
            return null;
        }

        $q1 = (int) self::quantile($values, 0.25);
        $q3 = (int) self::quantile($values, 0.75);
        $fence = (int) round(($q3 - $q1) * self::IQR_FACTOR);

        return [$q1 - $fence, $q3 + $fence];
    }

    /**
     * @param  list<int>  $values
     * @return array{min: int|null, median: int|null, max: int|null}
     */
    public static function summary(array $values): array
    {
        return [
            'min' => $values === [] ? null : min($values),
            'median' => self::median($values),
            'max' => $values === [] ? null : max($values),
        ];
    }
}
