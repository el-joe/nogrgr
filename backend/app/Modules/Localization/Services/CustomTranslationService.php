<?php

namespace App\Modules\Localization\Services;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Support\AiActions;
use App\Modules\Billing\Models\PaymentLog;
use App\Modules\Billing\Services\AddonPurchaseService;
use App\Modules\Billing\Services\InvoiceCheckoutService;
use App\Modules\Integrations\Exceptions\PaymentGatewayException;
use App\Modules\Localization\DTOs\CustomTranslationRunData;
use App\Modules\Localization\Enums\TranslationRunTrigger;
use App\Modules\Localization\Exceptions\TranslationRuleException;
use App\Modules\Localization\Models\Language;
use App\Modules\Localization\Models\StoreTranslationRun;
use App\Modules\Localization\Repositories\Contracts\LanguageRepositoryContract;
use App\Modules\Localization\Repositories\Contracts\StoreTranslationRunRepositoryContract;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Money\Money;
use App\Shared\Services\BaseService;
use Closure;

/**
 * Custom AI translation of a store's OWN content (decision #199): one run translates all
 * of it (or the chosen parts) into one store language — own products, imported products'
 * store texts, categories, pages, banners, flash sales, menus, e-mails, store settings and
 * storefront texts. The admin sets one USD price per language run (Admin › Settings ›
 * Platform › Billing, `billing.custom_translation_price_minor`):
 *  - price 0 → the run is queued at once;
 *  - price > 0 → an `ai_translation` add-on purchase + invoice paid through the shared
 *    invoice checkout (the same path as paid languages, USD only); the run is queued when
 *    the payment settles (CustomTranslationPurchasePaid → QueueCustomTranslationRun).
 * Never charged: retrying a failed run, the run included in a bought language (#45), the
 * weekly delta of a bought language, one item / field ("Translate" / "Suggest").
 * Nothing is charged while the store-translation AI action cannot run (decision #187).
 */
class CustomTranslationService extends BaseService
{
    public function __construct(
        private readonly StoreLanguageService $storeLanguages,
        private readonly StoreTranslationRunRepositoryContract $runs,
        private readonly LanguageRepositoryContract $languages,
        private readonly AddonPurchaseService $purchases,
        private readonly InvoiceCheckoutService $checkout,
    ) {}

    public function price(): Money
    {
        return Money::ofMinor(max(0, (int) config('billing.custom_translation_price_minor', 0)));
    }

    public function isFree(): bool
    {
        return ! $this->price()->isPositive();
    }

    /**
     * The reason no run can start now (store-translation AI action unavailable), or null.
     */
    public function unavailableReason(): ?string
    {
        return AiActions::reason(AiAction::StoreTranslation);
    }

    /**
     * Languages the store's content can be translated into: its own languages beyond
     * ar / en (bought or free, decision #184) — the run never writes ar / en, they are
     * the source languages of the store's content (code => name).
     *
     * @return array<string, string>
     */
    public function languages(Tenant $tenant): array
    {
        $options = [];

        foreach ($this->storeLanguages->storeLanguages($tenant) as $row) {
            if (! $row['core'] && $row['row'] !== null) {
                $language = $row['language'];
                $options[$row['code']] = (string) ($language?->native_name && $language->native_name !== $language->name ? $language->name.' · '.$language->native_name : ($language?->name ?: strtoupper($row['code'])));
            }
        }

        return $options;
    }

    /**
     * Start a custom run: refused before any payment when the language is not the
     * store's, a run of it is active or the AI cannot run.
     *
     * @param  (Closure(PaymentLog): array{success: string, cancel: string})  $returnUrls
     * @return array{run: StoreTranslationRun}|array{log: PaymentLog, redirect: string}
     *
     * @throws TranslationRuleException
     * @throws PaymentGatewayException
     */
    public function start(Tenant $tenant, CustomTranslationRunData $data, ?string $email, Closure $returnUrls): array
    {
        $code = strtolower($data->languageCode);
        $name = $this->ensureStartable($tenant, $code);

        if ($this->isFree()) {
            return ['run' => $this->storeLanguages->queueRun((int) $tenant->id, $this->languageId($code), $code, null, TranslationRunTrigger::Custom, $data->sections)];
        }

        if ($data->gateway === null) {
            throw TranslationRuleException::paymentRequired($this->price()->format());
        }

        $purchase = $this->purchases->purchaseCustomTranslation((int) $tenant->id, $code, $name, $this->price(), $data->sections, $tenant->name);
        $invoice = $this->purchases->invoiceFor($purchase) ?? throw TranslationRuleException::customLanguage();

        return $this->checkout->start(
            $invoice,
            $data->gateway,
            (string) __('localization::custom_translation.checkout_description', ['language' => $name, 'app' => config('app.name')]),
            $returnUrls,
            $email,
            app()->getLocale(),
            ['custom_translation' => $code, 'language_code' => $code],
        );
    }

    /**
     * Paid purchase → its run (once per purchase, StoreLanguageService::queueRun).
     *
     * @param  list<string>|null  $sections
     */
    public function queuePaidRun(int $tenantId, string $code, int $purchaseId, ?array $sections): StoreTranslationRun
    {
        return $this->storeLanguages->queueRun($tenantId, $this->languageId($code), $code, $purchaseId, TranslationRunTrigger::Custom, $sections);
    }

    /**
     * @return string the language name
     *
     * @throws TranslationRuleException
     */
    private function ensureStartable(Tenant $tenant, string $code): string
    {
        $languages = $this->languages($tenant);

        if (! array_key_exists($code, $languages)) {
            throw TranslationRuleException::customLanguage();
        }

        $reason = $this->unavailableReason();

        if ($reason !== null) {
            throw TranslationRuleException::aiUnavailable($reason);
        }

        $latest = $this->runs->latestByLanguage((int) $tenant->id)->get($code);

        if ($latest instanceof StoreTranslationRun && $latest->status->isActive()) {
            throw TranslationRuleException::runActive($languages[$code]);
        }

        return $languages[$code];
    }

    private function languageId(string $code): ?int
    {
        $language = $this->languages->query()->where('code', $code)->first();

        return $language instanceof Language ? (int) $language->id : null;
    }
}
