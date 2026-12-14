<?php

namespace App\Modules\Commerce\Http\Requests\Vendor\Concerns;

use App\Modules\Commerce\DTOs\Promotions\FlashSaleShareWarning;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Store promotion requests that can turn the store's share negative (flash sale, coupon,
 * "Add to flash sale"). Warn, never block: without `confirm_negative_share` and with
 * losing products the request answers 422 with a `confirm` block (title, message, product
 * lines, "Save anyway" / "Go back") that the panel shows in its confirm dialog
 * (resources/js/panels/ui/confirm.js) before re-sending with the flag; a forced POST
 * without the flag cannot skip the alert. With the flag it saves.
 */
trait ConfirmsNegativeShare
{
    public const CONFIRM_FIELD = 'confirm_negative_share';

    /**
     * Lines shown in the dialog before "and N more".
     */
    private const SHOWN_LINES = 5;

    public function negativeShareConfirmed(): bool
    {
        return $this->boolean(self::CONFIRM_FIELD);
    }

    /**
     * @param  Closure(): list<FlashSaleShareWarning>  $warnings  worst first; not run once confirmed (the scan is the slow part)
     */
    protected function requireNegativeShareConfirmation(Closure $warnings): void
    {
        if ($this->negativeShareConfirmed() || ($warnings = $warnings()) === []) {
            return;
        }

        $count = count($warnings);
        $worst = $warnings[0];
        $lines = array_map(static fn (FlashSaleShareWarning $warning): string => $warning->text(), array_slice($warnings, 0, self::SHOWN_LINES));

        if ($count > self::SHOWN_LINES) {
            $lines[] = __('commerce::vendor_promotions.negative_share.more', ['count' => $count - self::SHOWN_LINES]);
        }

        $message = __('commerce::vendor_promotions.negative_share.'.($count === 1 ? 'message_one' : 'message_many'), [
            'count' => $count,
            'worst' => $worst->share->format(),
        ]);

        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => $message,
            'errors' => [],
            'confirm' => [
                'field' => self::CONFIRM_FIELD,
                'title' => __('commerce::vendor_promotions.negative_share.title'),
                'message' => $message,
                'items' => $lines,
                'confirm_label' => __('commerce::vendor_promotions.negative_share.save_anyway'),
                'cancel_label' => __('commerce::vendor_promotions.negative_share.go_back'),
            ],
            'data' => [
                'worst_share' => $worst->share->format(),
                'warnings' => array_map(static fn (FlashSaleShareWarning $warning): array => $warning->toArray(), $warnings),
            ],
        ], 422));
    }
}
