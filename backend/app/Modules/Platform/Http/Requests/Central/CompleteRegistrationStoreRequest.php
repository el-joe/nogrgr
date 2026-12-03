<?php

namespace App\Modules\Platform\Http\Requests\Central;

use App\Modules\Catalog\Services\CategoryService;
use App\Modules\Catalog\Services\StoreCategoryQuota;
use App\Modules\Platform\Rules\ValidTenantSlug;
use App\Modules\Platform\Services\VendorRegistrationService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Complete registration › store step (WEB-018a): store name, sub-domain (always: the
 * store also lives there while a custom domain is connected), optional custom domain
 * the default profit margin (0–1000 % with up to two decimals → basis points, decision
 * #160, as the old registration) and the store categories: active top-level catalog
 * categories that hold published products, at most the plan's PlanLimit::Categories,
 * required while any are offered. A plan with "All categories" (limit null / 0, decision
 * #201) asks nothing: the store sells every top-level category.
 */
class CompleteRegistrationStoreRequest extends FormRequest
{
    /** Old registration range (decision #160). */
    public const MAX_PROFIT_PERCENT = 1000;

    /** @var list<int> category ids offered on this registration's store step */
    private array $categoryOptions = [];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'store_name' => is_string($this->input('store_name')) ? trim($this->input('store_name')) : $this->input('store_name'),
            'slug' => StoreAddressCheck::normalizeSlug($this->input('slug')),
            'custom_domain' => $this->input('domain_type') === 'custom' ? StoreAddressCheck::normalizeDomain($this->input('custom_domain')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $service = app(VendorRegistrationService::class);
        $check = new StoreAddressCheck($service);
        $registration = $service->resolveToken((string) $this->input('token'));
        $registrationId = $registration?->id;
        $options = $registration !== null && ! $service->includesAllCategories($registration) ? array_keys(app(CategoryService::class)->registrationOptions()) : [];
        $limit = $registration !== null ? $service->categoryLimit($registration) : null;
        $this->categoryOptions = $options;

        return [
            'token' => ['required', 'string', 'max:128'],
            'store_name' => ['required', 'string', 'max:120'],
            'slug' => ['bail', 'required', 'string', 'max:63', new ValidTenantSlug, function (string $attribute, mixed $value, Closure $fail) use ($check, $registrationId): void {
                $error = $check->slugError((string) $value, $registrationId);

                if ($error !== null) {
                    $fail($error);
                }
            }],
            'domain_type' => ['required', Rule::in(['subdomain', 'custom'])],
            'custom_domain' => ['bail', 'nullable', 'required_if:domain_type,custom', 'string', 'max:253', function (string $attribute, mixed $value, Closure $fail) use ($check): void {
                $error = $check->domainError((string) $value);

                if ($error !== null) {
                    $fail($error);
                }
            }],
            'profit_percent' => ['required', 'numeric', 'between:0,'.self::MAX_PROFIT_PERCENT, 'decimal:0,2'],
            'category_ids' => array_values(array_filter([
                Rule::requiredIf($options !== []),
                'nullable',
                'array',
                $limit !== null ? function (string $attribute, mixed $value, Closure $fail) use ($limit): void {
                    if (is_array($value) && StoreCategoryQuota::count($value) > $limit) {
                        $fail(__('validation.max.array', ['max' => $limit]));
                    }
                } : null,
            ])),
            'category_ids.*' => $options === [] ? ['nullable'] : ['integer', 'distinct', Rule::in($options)],
        ];
    }

    /**
     * @return list<int>
     */
    public function categoryIds(): array
    {
        if ($this->categoryOptions === []) {
            return [];
        }

        return array_values(array_map('intval', (array) $this->validated('category_ids', [])));
    }

    public function profitPercentBps(): int
    {
        return (int) round(((float) $this->validated('profit_percent')) * 100);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'store_name' => __('platform::register.store.store_name'),
            'slug' => __('platform::register.store.address'),
            'domain_type' => __('platform::register.store.domain_type'),
            'custom_domain' => __('platform::register.store.custom_domain'),
            'profit_percent' => __('platform::register.store.profit'),
            'category_ids' => __('platform::register.store.categories'),
            'category_ids.*' => __('platform::register.store.categories'),
        ];
    }
}
