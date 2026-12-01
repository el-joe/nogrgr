<?php

namespace App\Modules\Reporting\Http\Requests\Vendor;

use App\Modules\Reporting\DTOs\ReportFilterData;
use App\Modules\Reporting\Enums\DashboardPeriod;
use App\Modules\Reporting\Http\Requests\Admin\ReportFilterRequest;
use Illuminate\Validation\Rule;

/**
 * Vendor analytics filters: ?period= (DashboardPeriod preset) or ?from=&to= (same 3-year cap as the admin reports). The
 * store is always the current tenant; a `tenant_id` / `country_id` in the query is ignored.
 */
class AnalyticsFilterRequest extends ReportFilterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::enum(DashboardPeriod::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function filters(): ReportFilterData
    {
        $validated = $this->validated();
        $tenantId = (int) tenant()?->getTenantKey();
        $period = $this->period();

        if ($period !== null && ($validated['from'] ?? null) === null && ($validated['to'] ?? null) === null) {
            return $period->filters($tenantId);
        }

        return ReportFilterData::fromInput([
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'tenant_id' => $tenantId,
        ]);
    }

    /**
     * The picked period preset ("12 Months" select, Figma 12:16223); null = explicit from/to.
     */
    public function period(): ?DashboardPeriod
    {
        $value = $this->validated()['period'] ?? null;

        return is_string($value) ? DashboardPeriod::tryFrom($value) : null;
    }
}
