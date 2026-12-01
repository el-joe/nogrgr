<?php

namespace App\Modules\Platform\Services;

use App\Modules\Platform\DTOs\Logo\LogoSettingsData;
use App\Modules\Platform\DTOs\Logo\StoreLogoView;
use App\Modules\Platform\Enums\LogoType;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Repositories\Contracts\StoreSettingRepositoryContract;
use App\Shared\Services\BaseService;
use App\Shared\Support\Locale;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

        return self::storeUrl($tenant).'/tenancy/assets/'.$path;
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

        $disk = Storage::disk('public');
        $previous = $this->logoPath();
        $path = $file->storeAs(self::LOGO_DIRECTORY, 'logo-'.now()->format('YmdHis').'-'.bin2hex(random_bytes(3)).'.'.strtolower($file->getClientOriginalExtension() ?: 'png'), 'public');

        if (! is_string($path)) {
            throw new LogicException('The store logo could not be stored.');
        }

        $this->settings->put(StoreSettingKey::LogoPath, $path);

        if ($previous !== null && $previous !== $path) {
            $disk->delete($previous);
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
        Storage::disk('public')->delete($previous);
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
