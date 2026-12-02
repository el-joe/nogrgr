<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Parts of a store a vendor can translate on their own ("Translate one part", decision
 * #185): each is one or more sections of the store translation run.
 */
enum StoreTranslationScope: string
{
    use HasEnumHelpers;

    case StaticTexts = 'static_texts';
    case Products = 'products';
    case Categories = 'categories';
    case StoreInfo = 'store_info';
    case Pages = 'pages';
    case Marketing = 'marketing';
    case Navigation = 'navigation';
    case Emails = 'emails';

    /**
     * @return list<StoreTranslationSection>
     */
    public function sections(): array
    {
        return match ($this) {
            self::StaticTexts => [StoreTranslationSection::StaticTexts],
            self::Products => [StoreTranslationSection::Products, StoreTranslationSection::Variants, StoreTranslationSection::ProductOverrides, StoreTranslationSection::VariantOverrides],
            self::Categories => [StoreTranslationSection::Categories],
            self::StoreInfo => [StoreTranslationSection::StoreSettings],
            self::Pages => [StoreTranslationSection::Pages],
            self::Marketing => [StoreTranslationSection::Banners, StoreTranslationSection::FlashSales],
            self::Navigation => [StoreTranslationSection::MenuLinks],
            self::Emails => [StoreTranslationSection::EmailTemplates],
        };
    }

    public function description(): string
    {
        return (string) __('ai::ai_translation.parts.scopes.'.$this->value);
    }

    /**
     * Section values of several scopes, in run order.
     *
     * @param  list<self>  $scopes
     * @return list<string>
     */
    public static function sectionValues(array $scopes): array
    {
        $wanted = [];

        foreach ($scopes as $scope) {
            foreach ($scope->sections() as $section) {
                $wanted[$section->value] = true;
            }
        }

        return array_values(array_filter(StoreTranslationSection::values(), static fn (string $value): bool => isset($wanted[$value])));
    }

    /**
     * Scopes fully or partly covered by a run's sections (history label).
     *
     * @param  list<string>  $sections
     * @return list<self>
     */
    public static function fromSections(array $sections): array
    {
        return array_values(array_filter(self::cases(), static fn (self $scope): bool => array_intersect(array_map(static fn (StoreTranslationSection $section): string => $section->value, $scope->sections()), $sections) !== []));
    }
}
