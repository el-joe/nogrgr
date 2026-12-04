<?php

namespace App\Modules\Platform\Services;

use App\Modules\Platform\DTOs\Logo\LogoSettingsData;
use App\Modules\Platform\DTOs\Logo\StoreLogoView;
use App\Modules\Platform\Enums\LogoType;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Repositories\Contracts\StoreSettingRepositoryContract;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use App\Shared\Services\BaseService;
use App\Shared\Support\Locale;
use Illuminate\Http\UploadedFile;
use LogicException;

/**
 * Store settings of the current tenant (tenant DB `store_settings`). The logo lives on
 * the tenant-suffixed `public` disk and is served by stancl's tenant asset route on the
 * store's own host, so its URL is valid from both vendor panel host modes and the
 * storefront.
 */
class StoreSettingsService extends BaseService
{
    public const LOGO_DIRECTORY = 'branding';

    public function __construct(private readonly StoreSettingRepositoryContract $settings) {}

    public function logoPath(): ?string
    {
        $path = $this->settings->get(StoreSettingKey::LogoPath);

        return is_string($path) && $path !== '' ? $path : null;
    }

    public function logoUrl(): ?string
    {
        $path = $this->logoPath();
        $tenant = tenant();

        if ($path === null || ! $tenant instanceof Tenant) {
            return null;
        }

        return self::assetOrigin($tenant).'/tenancy/assets/'.$path;
    }

    public function logoSettings(): LogoSettingsData
    {
        return LogoSettingsData::fromSetting($this->settings->get(StoreSettingKey::LogoStyle));
    }

    public function saveLogoSettings(LogoSettingsData $data): void
    {
        $this->settings->put(StoreSettingKey::LogoStyle, $data->toSetting());
    }

    /**
     * New store default: a text logo with the store name in the default style, so the
     * store has a logo from day one. Only when no logo style was ever saved and no image was
     * uploaded, so re-runs never overwrite the owner's choice; the owner changes it in
     * Appearance › Logo.
     */
    public function useDefaultTextLogo(string $storeName): void
    {
        $storeName = trim($storeName);

        if ($storeName === '' || $this->settings->get(StoreSettingKey::LogoStyle) !== null || $this->logoPath() !== null) {
            return;
        }

        $this->saveLogoSettings(new LogoSettingsData(type: LogoType::Text, text: LogoSettingsData::cleanText(['en' => $storeName])));
    }

    /**
     * Switches between the image and the text logo, keeping the other one's data.
     */
    public function useLogoType(LogoType $type): void
    {
        $settings = $this->logoSettings();

        if ($settings->type !== $type) {
            $this->saveLogoSettings($settings->withType($type));
        }
    }

    /**
     * The logo shown to shoppers is the text wordmark (text type with a wordmark).
     */
    public function usesTextLogo(): bool
    {
        $settings = $this->logoSettings();

        return $settings->isText() && $settings->hasText();
    }

    /**
     * The logo to show for a language: text wordmark (text type), uploaded image, or the
     * store name when neither is set.
     */
    public function logoView(string $storeName, ?string $locale = null, ?string $direction = null): StoreLogoView
    {
        $locale ??= app()->getLocale();
        $direction ??= Locale::direction($locale);
        $settings = $this->logoSettings();

        if ($settings->isText() && $settings->hasText()) {
            return new StoreLogoView(StoreLogoView::TEXT, $settings->textFor($locale, $storeName), font: $settings->fontFor($direction), style: $settings);
        }

        $url = $this->logoUrl();

        return $url !== null
            ? new StoreLogoView(StoreLogoView::IMAGE, $storeName, imageUrl: $url)
            : new StoreLogoView(StoreLogoView::NAME, $storeName);
    }

    /**
     * Setup checklist "logo" step: an uploaded image OR a non-empty text logo.
     */
    public function logoIsConfigured(): bool
    {
        return $this->usesTextLogo() || $this->logoPath() !== null;
    }

    /**
     * Replaces the store logo (PNG / JPG / WebP / SVG, validated by the FormRequest).
     */
    public function replaceLogo(UploadedFile $file): string
    {
        if (! tenancy()->initialized) {
            throw new LogicException('The store logo is written inside tenant context.');
        }

        $previous = $this->logoPath();
        $path = app(ImageOptimizer::class)->store($file, self::LOGO_DIRECTORY, 'public', ImagePlacement::Logo, 'logo-'.now()->format('YmdHis').'-'.bin2hex(random_bytes(3)))->path;

        $this->settings->put(StoreSettingKey::LogoPath, $path);

        if ($previous !== null && $previous !== $path) {
            app(ImageOptimizer::class)->delete('public', $previous, ImagePlacement::Logo);
        }

        return $path;
    }

    /**
     * Clears the store logo (the storefront falls back to the store name) and deletes the file.
     */
    public function removeLogo(): void
    {
        $previous = $this->logoPath();

        if ($previous === null) {
            return;
        }

        $this->settings->forget(StoreSettingKey::LogoPath);
        app(ImageOptimizer::class)->delete('public', $previous, ImagePlacement::Logo);
    }

    public function timestamp(StoreSettingKey $key): ?string
    {
        $value = $this->settings->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function stamp(StoreSettingKey $key): void
    {
        $this->settings->put($key, now()->toIso8601String());
    }

    public function clear(StoreSettingKey $key): void
    {
        $this->settings->forget($key);
    }

    /**
     * Origin to serve a store's uploads (`/tenancy/assets/…`) from (decision #192): the host,
     * port and scheme of the current request when it is answered by that store (sub-domain or
     * custom domain), so a page never mixes hosts; otherwise (console, queued mail, a central
     * host with the X-Tenant header, another store) the store's sub-domain, like storeUrl().
     */
    public static function assetOrigin(Tenant $tenant): string
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return self::storeUrl($tenant);
        }

        $request = request();
        $current = tenancy()->initialized ? tenant() : null;

        if ($current instanceof Tenant && (string) $current->getTenantKey() === (string) $tenant->getTenantKey()
            && ! in_array($request->getHost(), (array) config('tenancy.central_domains', []), true)) {
            return $request->getSchemeAndHttpHost();
        }

        return self::storeUrl($tenant);
    }

    /**
     * Public storefront base URL of a store (its default sub-domain).
     */
    public static function storeUrl(Tenant $tenant): string
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return 'https://'.$tenant->subdomainHost();
        }

        $request = request();
        $port = $request->getPort();
        $standard = $port === null || in_array((int) $port, [80, 443], true);

        return $request->getScheme().'://'.$tenant->subdomainHost().($standard ? '' : ':'.$port);
    }
}
