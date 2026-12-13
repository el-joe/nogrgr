<?php

namespace App\Modules\Storefront\Services\Appearance;

use App\Modules\Platform\DTOs\Logo\LogoSettingsData;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Repositories\Contracts\StoreSettingRepositoryContract;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Modules\Storefront\DTOs\Appearance\AppearanceColorsData;
use App\Modules\Storefront\DTOs\Appearance\FooterSettingsData;
use App\Modules\Storefront\DTOs\Appearance\PromoBarData;
use App\Modules\Storefront\DTOs\Appearance\SocialLinkData;
use App\Modules\Storefront\Models\StoreSocialLink;
use App\Modules\Storefront\Repositories\Contracts\StoreSocialLinkRepositoryContract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;

/**
 * Vendor › Your store › Appearance (VEN-034, tenant context): logo, colours & fonts,
 * promo bar, footer text and social links (header / footer menus: Store design › Menus,
 * StoreMenuService). Scalar settings live in the tenant `store_settings` (StoreSettingKey),
 * social profiles in `store_social_links`.
 * The storefront reads them through StorefrontAppearance.
 */
class StoreAppearanceService
{
    public function __construct(
        private readonly StoreSettingRepositoryContract $settings,
        private readonly StoreSettingsService $storeSettings,
        private readonly StoreSocialLinkRepositoryContract $social,
    ) {}

    public function colors(): AppearanceColorsData
    {
        return AppearanceColorsData::fromSetting($this->settings->get(StoreSettingKey::AppearanceColors));
    }

    public function saveColors(AppearanceColorsData $data): void
    {
        $data->isDefault()
            ? $this->settings->forget(StoreSettingKey::AppearanceColors)
            : $this->settings->put(StoreSettingKey::AppearanceColors, $data->toSetting());
    }

    /**
     * "Reset": back to the active theme's own colours and fonts.
     */
    public function resetColors(): void
    {
        $this->settings->forget(StoreSettingKey::AppearanceColors);
    }

    public function promo(): PromoBarData
    {
        return PromoBarData::fromSetting($this->settings->get(StoreSettingKey::PromoBar));
    }

    public function savePromo(PromoBarData $data): void
    {
        $this->settings->put(StoreSettingKey::PromoBar, $data->toSetting());
    }

    public function footer(): FooterSettingsData
    {
        return FooterSettingsData::fromSetting($this->settings->get(StoreSettingKey::FooterSettings));
    }

    public function saveFooter(FooterSettingsData $data): void
    {
        $this->settings->put(StoreSettingKey::FooterSettings, $data->toSetting());
    }

    public function logoUrl(): ?string
    {
        return $this->storeSettings->logoUrl();
    }

    public function replaceLogo(UploadedFile $file): void
    {
        $this->storeSettings->replaceLogo($file);
    }

    public function removeLogo(): void
    {
        $this->storeSettings->removeLogo();
    }

    public function logoStyle(): LogoSettingsData
    {
        return $this->storeSettings->logoSettings();
    }

    public function saveLogoStyle(LogoSettingsData $data): void
    {
        $this->storeSettings->saveLogoSettings($data);
    }

    /**
     * @return Collection<int, StoreSocialLink>
     */
    public function socialLinks(): Collection
    {
        return $this->social->ordered();
    }

    /**
     * @return list<string>
     */
    public function usedNetworks(): array
    {
        return $this->social->usedNetworks();
    }

    public function findSocial(int $id): StoreSocialLink
    {
        /** @var StoreSocialLink $link */
        $link = $this->social->findOrFail($id);

        return $link;
    }

    public function createSocial(SocialLinkData $data): StoreSocialLink
    {
        /** @var StoreSocialLink $link */
        $link = $this->social->create([
            'network' => $data->network,
            'url' => $data->url,
            'is_active' => $data->isActive,
            'sort_order' => $this->social->nextSortOrder(),
        ]);

        return $link;
    }

    public function updateSocial(StoreSocialLink $link, SocialLinkData $data): StoreSocialLink
    {
        /** @var StoreSocialLink $updated */
        $updated = $this->social->update($link, ['network' => $data->network, 'url' => $data->url, 'is_active' => $data->isActive]);

        return $updated;
    }

    public function setSocialActive(StoreSocialLink $link, bool $active): void
    {
        $this->social->update($link, ['is_active' => $active]);
    }

    public function deleteSocial(StoreSocialLink $link): void
    {
        $this->social->delete($link);
    }
}
