<?php

namespace App\Modules\Catalog\Http\Requests\Vendor;

use App\Modules\Catalog\DTOs\Vendor\PriceListData;
use App\Modules\Catalog\Http\Requests\Vendor\Concerns\ValidatesMarkupRows;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Price list modal save (VEN-010a, decision #206): the changed product / variant rows,
 * per selling country and the "default" fallback.
 */
class PriceListUpdateRequest extends FormRequest
{
    use ValidatesMarkupRows;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->markupRowRules();
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return $this->markupRowChecks();
    }

    public function toData(): PriceListData
    {
        /** @var array<string, array<string, array{profit_type: string, profit_value: float|int|string}>> $pricing */
        $pricing = (array) $this->validated('pricing', []);

        return new PriceListData($pricing);
    }
}
