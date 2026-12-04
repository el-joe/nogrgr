<?php

namespace App\Modules\Storefront\Services;

use App\Modules\Commerce\Support\MoneyPresenter;
use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Models\Currency;
use App\Modules\Localization\Repositories\Contracts\CurrencyRepositoryContract;
use App\Modules\Localization\Services\StoreCountries;
use App\Modules\Localization\Services\StoreCurrencyService;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\DTOs\ResolvedThemeData;
use App\Modules\Storefront\Enums\StoreLayoutScope;
use App\Modules\Storefront\Models\Theme;
use App\Modules\Storefront\Services\CustomThemes\CustomThemePreviewService;
use App\Modules\Storefront\Services\Layouts\StoreLayoutPreviewService;
use App\Modules\Storefront\Services\Themes\ThemePreviewService;
use App\Shared\Money\Money;
use App\Shared\Support\Locale;
use Illuminate\Http\Request;

/**
 * Per-request storefront context (scoped singleton): the shopping country, display
 * currency and resolved theme. Every storefront page / partial reads these from here.
 *
 * Country (drives sellable products and prices, as the old storefront): the switcher
 * choice in the session → the `?country=XX` test override kept in the session → the visitor
 * country (CDN header / Accept-Language region) → the store default → the first selling
 * country. Currency is display-only: the session choice, else the country's currency when active,
 * else the platform's default display currency, else the base (USD).
 *
 * Delivery country (decision #198): `country()` is the country the shopper delivers to. The
 * switcher sets it once (and a signed-in shopper's saved address in that country, see
 * StorefrontPreferencesService); a checkout address in another country then overrides it
 * (`deliverTo()`), so pages, cart and checkout price for one country. Currency, language and
 * theme keep following the switcher / detected country (`switcherCountry()`).
 *
 * Manual vs automatic (decision #179): only a choice the shopper made is stored (country and
 * currency in the session, language in the `locale` cookie) and it always wins; without one
 * the currency and the language are derived from the country on every request, so they follow
 * it when it changes.
 */
class StorefrontContext
{
    public const COUNTRY_SESSION_KEY = 'storefront.country_id';

    public const CURRENCY_SESSION_KEY = 'storefront.currency';

    /** ISO2 of the last `?country=XX` (detection override for QA / operators, as the old storefront). */
    public const COUNTRY_OVERRIDE_SESSION_KEY = 'storefront.country_override';

    public const COUNTRY_OVERRIDE_PARAMETER = 'country';

    /** Country of the delivery address chosen at checkout when it differs from the switcher's (#198). */
    public const DELIVERY_COUNTRY_SESSION_KEY = 'storefront.delivery_country_id';

    /** Saved address the shopper delivers to (switcher pick or checkout choice, #198). */
    public const DELIVERY_ADDRESS_SESSION_KEY = 'storefront.delivery_address_id';

    private ?Country $country = null;

    private bool $countryResolved = false;

    /** Visibility country fixed by pinCountries() (background index rebuilds have no visitor). */
    private ?int $pinnedVisibilityCountryId = null;

    private ?Country $switcherCountry = null;

    private bool $switcherCountryResolved = false;

    private ?Currency $currency = null;

    private bool $currencyResolved = false;

    /** Vendor theme preview of this browser session (VEN-030, decision #85). */
    private ?ResolvedThemeData $preview = null;

    private ?Request $previewRequest = null;

    public function __construct(
        private readonly StoreCountries $countries,
        private readonly StoreThemeService $themes,
        private readonly CurrencyRepositoryContract $currencies,
        private readonly MoneyPresenter $money,
        private readonly ThemePreviewService $previews,
        private readonly StoreCurrencyService $storeCurrencies,
        private readonly CustomThemePreviewService $customPreviews,
    ) {}

    public function country(): ?Country
    {
        if ($this->countryResolved) {
            return $this->country;
        }

        $this->countryResolved = true;

        return $this->country = $this->resolveCountry();
    }

    public function countryId(): ?int
    {
        return $this->country()?->id;
    }

    /**
     * The switcher pick / detected country, without a checkout address override: currency,
     * language and theme follow it.
     */
    public function switcherCountry(): ?Country
    {
        if ($this->switcherCountryResolved) {
            return $this->switcherCountry;
        }

        $this->switcherCountryResolved = true;

        return $this->switcherCountry = $this->resolveSwitcherCountry();
    }

    /**
     * The shopper delivers to this country (a checkout address): pages, cart and checkout
     * price for it from now on, until the switcher is used again. Returns true when the
     * delivery country changed.
     */
    public function deliverTo(int $countryId, ?int $addressId = null): bool
    {
        if (! request()->hasSession() || ! $this->countries->isAvailable($countryId)) {
            return false;
        }

        $changed = $this->countryId() !== $countryId;
        $session = request()->session();

        if ($this->switcherCountry()?->id === $countryId) {
            $session->forget(self::DELIVERY_COUNTRY_SESSION_KEY);
        } else {
            $session->put(self::DELIVERY_COUNTRY_SESSION_KEY, $countryId);
        }

        if ($addressId !== null) {
            $session->put(self::DELIVERY_ADDRESS_SESSION_KEY, $addressId);
        }

        $this->countryResolved = false;

        return $changed;
    }

    /**
     * The saved address picked for delivery (switcher or checkout), if any.
     */
    public function deliveryAddressId(): ?int
    {
        $id = request()->hasSession() ? request()->session()->get(self::DELIVERY_ADDRESS_SESSION_KEY) : null;

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * The switcher picked a saved address of its country (or none: forget the earlier one).
     */
    public function rememberDeliveryAddress(?int $addressId): void
    {
        if (! request()->hasSession()) {
            return;
        }

        if ($addressId === null) {
            request()->session()->forget(self::DELIVERY_ADDRESS_SESSION_KEY);

            return;
        }

        request()->session()->put(self::DELIVERY_ADDRESS_SESSION_KEY, $addressId);
    }

    /**
     * "Sold in countries" visibility uses the detected country, never a manual pick
     * (ORDER_FORMULAS.md §1).
     */
    public function visibilityCountryId(): ?int
    {
        if ($this->pinnedVisibilityCountryId !== null) {
            return $this->pinnedVisibilityCountryId;
        }

        return $this->countries->findByIso2($this->detectedIso2() ?? Locale::visitorCountry())->id ?? $this->countryId();
    }

    /**
     * `?country=XX`: the visitor is treated as coming from that country from now on (kept in
     * the session). It is a new detection, so an earlier switcher country pick is dropped;
     * manual language / currency picks stay.
     */
    public function applyCountryOverride(Request $request): void
    {
        $iso2 = $request->query(self::COUNTRY_OVERRIDE_PARAMETER);

        if (! is_string($iso2) || preg_match('/^[A-Za-z]{2}$/', $iso2) !== 1 || ! $request->hasSession()) {
            return;
        }

        $request->session()->put(self::COUNTRY_OVERRIDE_SESSION_KEY, strtoupper($iso2));
        $request->session()->forget([self::COUNTRY_SESSION_KEY, self::DELIVERY_COUNTRY_SESSION_KEY, self::DELIVERY_ADDRESS_SESSION_KEY]);
        $this->countryResolved = false;
        $this->switcherCountryResolved = false;
        $this->currencyResolved = false;
    }

    /**
     * Country the automatic language follows: the shopper's switcher pick, else the detected
     * country when the store sells there; null (store default language) otherwise.
     */
    public function languageCountry(): ?Country
    {
        $session = request()->hasSession() ? request()->session()->get(self::COUNTRY_SESSION_KEY) : null;

        if (is_numeric($session) && ($country = $this->countries->find((int) $session)) !== null) {
            return $country;
        }

        $iso2 = $this->detectedIso2();

        return $iso2 !== null ? $this->countries->findByIso2($iso2) : null;
    }

    public function hasManualCurrency(): bool
    {
        return request()->hasSession() && request()->session()->has(self::CURRENCY_SESSION_KEY);
    }

    public function hasManualCountry(): bool
    {
        return request()->hasSession() && request()->session()->has(self::COUNTRY_SESSION_KEY);
    }

    /**
     * Pre-selected country of storefront phone fields (ISO2): the geo result, else the
     * ship-to country the shopper sees (never a bare browser-language guess before it).
     */
    public function phoneCountry(): string
    {
        return strtoupper(Locale::geoCountry() ?? $this->country()->iso2 ?? Locale::visitorCountry());
    }

    public function theme(): ResolvedThemeData
    {
        // Memo per request object (the scoped context can outlive one request in tests / workers).
        if ($this->previewRequest !== request()) {
            $this->previewRequest = request();
            $this->preview = $this->previews->current(request());

            // A custom Twig theme version preview (decision #121) renders over the store's built-in theme.
            if ($this->preview === null && ($custom = $this->customPreviews->current(request())) !== null) {
                $this->preview = $this->themes->resolveBuiltIn($this->switcherCountry()?->id)->withCustom($custom->id, $custom->name.' '.$custom->version);
            }

            // Page-builder draft preview (VEN-032): the home renders the theme the layout was built for, in its country.
            if ($this->preview === null && ($layout = app(StoreLayoutPreviewService::class)->current(request())) !== null
                && $layout->scope === StoreLayoutScope::Home && $layout->theme_id !== null
                && ($theme = $this->themes->activeThemes()->find($layout->theme_id)) instanceof Theme) {
                $this->preview = ResolvedThemeData::fromTheme($theme, true);

                if ($layout->country_id !== null && request()->hasSession()) {
                    request()->session()->put(self::COUNTRY_SESSION_KEY, $layout->country_id);
                    $this->countryResolved = false;
                    $this->switcherCountryResolved = false;
                }
            }

            // A preview link may carry the shopping country (decision #85).
            if ($this->preview !== null && request()->query('tp_country') !== null) {
                $this->countryResolved = false;
                $this->switcherCountryResolved = false;
            }
        }

        return $this->preview ?? $this->themes->resolve($this->switcherCountry()?->id);
    }

    /**
     * The vendor theme preview of this browser session, if any (VEN-030, QA-P8-009).
     */
    public function preview(): ?ResolvedThemeData
    {
        $this->theme();

        return $this->preview;
    }

    public function family(): string
    {
        return $this->theme()->family->value;
    }

    /**
     * Display currency (null = base USD).
     */
    public function currency(): ?Currency
    {
        if ($this->currencyResolved) {
            return $this->currency;
        }

        $this->currencyResolved = true;
        // Session choice when the store still offers it, else the country's currency when the
        // store shows it by default there (VEN-072), else the platform's default display
        // currency (cached, no query), else USD.
        $code = request()->hasSession() ? request()->session()->get(self::CURRENCY_SESSION_KEY) : null;
        $currency = is_string($code) && $code !== '' ? $this->currencies->findByCode(strtoupper($code)) : null;
        $currency = $currency !== null && $this->storeCurrencies->isAvailable($currency) ? $currency : null;

        if ($currency === null) {
            $code = $this->switcherCountry()?->currency_code;
            $currency = is_string($code) && $code !== '' ? $this->currencies->findByCode(strtoupper($code)) : null;
            $currency = $currency !== null && $this->storeCurrencies->isCountryDefault($currency) ? $currency : null;
            $currency ??= $this->storeCurrencies->fallback();
        }

        return $this->currency = $currency !== null && $currency->is_active && ! $currency->isBase() ? $currency : null;
    }

    public function currencyCode(): string
    {
        return $this->currency()->code ?? Money::BASE_CURRENCY;
    }

    /**
     * USD amount formatted in the display currency (conversion is display-only).
     */
    public function formatMoney(Money|int $amount): string
    {
        $this->money->useDisplayCurrency($this->currency()?->code);
        $presented = $this->money->present($amount);

        return $presented['display']['formatted'] ?? $presented['formatted'];
    }

    /**
     * Switcher choices (validated by the caller): kept in the session.
     */
    public function remember(?int $countryId, ?string $currency): void
    {
        if (! request()->hasSession()) {
            return;
        }

        if ($countryId !== null) {
            // The switcher sets the delivery country once: an earlier checkout address override goes.
            request()->session()->put(self::COUNTRY_SESSION_KEY, $countryId);
            request()->session()->forget(self::DELIVERY_COUNTRY_SESSION_KEY);
        }

        if ($currency !== null) {
            request()->session()->put(self::CURRENCY_SESSION_KEY, strtoupper($currency));
        }

        $this->countryResolved = false;
        $this->switcherCountryResolved = false;
        $this->currencyResolved = false;
    }

    /**
     * JSON API request (Store API catalog, mobile app): shopping country from `X-Country` /
     * `X-Country-Code` (ISO2, only a country the store sells in) and display currency from
     * `X-Currency` (only one the store offers). Missing / unknown values fall back to the
     * normal resolution (visitor → store default).
     */
    /**
     * Fixes the shopping and visibility country for work done without a visitor (a queued
     * storefront index rebuild reproduces the request that asked for it).
     */
    public function pinCountries(int $countryId, ?int $visibilityCountryId): void
    {
        $this->country = $this->countries->find($countryId);
        $this->countryResolved = true;
        $this->pinnedVisibilityCountryId = $visibilityCountryId;
    }

    public function useApiPreferences(?string $countryIso2, ?string $currencyCode): void
    {
        $this->countryResolved = false;
        $this->switcherCountryResolved = false;
        $this->currencyResolved = false;

        if (is_string($countryIso2) && preg_match('/^[A-Za-z]{2}$/', $countryIso2) === 1 && ($country = $this->countries->findByIso2(strtoupper($countryIso2))) !== null) {
            $this->country = $country;
            $this->countryResolved = true;
            $this->switcherCountry = $country;
            $this->switcherCountryResolved = true;
        }

        if (is_string($currencyCode) && preg_match('/^[A-Za-z]{3}$/', $currencyCode) === 1) {
            $currency = $this->currencies->findByCode(strtoupper($currencyCode));

            if ($currency !== null && ($currency->isBase() || ($currency->is_active && $this->storeCurrencies->isAvailable($currency)))) {
                $this->currency = $currency->isBase() ? null : $currency;
                $this->currencyResolved = true;
            }
        }

        $this->money->useDisplayCurrency($this->currency()?->code);
    }

    /**
     * Data island for the storefront JS (`<script type="application/json" id="sf-context">`).
     *
     * @return array<string, mixed>
     */
    public function toClient(): array
    {
        $country = $this->country();

        return [
            'locale' => app()->getLocale(),
            'dir' => Locale::direction(),
            'country' => $country !== null ? ['id' => $country->id, 'iso2' => strtolower($country->iso2), 'name' => $country->name] : null,
            'currency' => $this->currencyCode(),
            'theme' => $this->theme()->toArray(),
        ];
    }

    private function resolveCountry(): ?Country
    {
        $delivery = request()->hasSession() ? request()->session()->get(self::DELIVERY_COUNTRY_SESSION_KEY) : null;

        if (is_numeric($delivery) && ($country = $this->countries->find((int) $delivery)) !== null) {
            return $country;
        }

        return $this->switcherCountry();
    }

    private function resolveSwitcherCountry(): ?Country
    {
        $session = request()->hasSession() ? request()->session()->get(self::COUNTRY_SESSION_KEY) : null;

        if (is_numeric($session) && ($country = $this->countries->find((int) $session)) !== null) {
            return $country;
        }

        if (($country = $this->countries->findByIso2($this->detectedIso2() ?? Locale::visitorCountry())) !== null) {
            return $country;
        }

        $tenant = tenancy()->initialized ? tenant() : null;
        $default = $tenant instanceof Tenant ? $tenant->default_country_id : null;

        if ($default !== null && ($country = $this->countries->find((int) $default)) !== null) {
            return $country;
        }

        return $this->countries->available()->first();
    }

    /**
     * Detected visitor country (ISO2): the `?country=XX` override of this session, else the
     * request's own signal (geo header, Accept-Language region); null when there is none.
     */
    private function detectedIso2(): ?string
    {
        $override = request()->hasSession() ? request()->session()->get(self::COUNTRY_OVERRIDE_SESSION_KEY) : null;

        return is_string($override) && preg_match('/^[A-Z]{2}$/', $override) === 1 ? $override : Locale::detectedCountry();
    }
}
