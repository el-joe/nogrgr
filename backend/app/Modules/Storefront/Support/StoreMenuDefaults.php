<?php

namespace App\Modules\Storefront\Support;

use App\Modules\Storefront\DTOs\ResolvedThemeData;
use App\Modules\Storefront\Enums\BuiltinStoreLink;
use App\Modules\Storefront\Enums\SystemStorePage;
use App\Modules\Storefront\Enums\ThemeFamily;

/**
 * The footer every theme shipped before footers became editable (Store design › Menus):
 * columns, their links and the bottom-bar links, as StoreMenuService seeds them for a store.
 *
 *  - Ecommet (Figma 1:573 / 1:1162): every system page in the Figma order + sitemap / support.
 *  - Elora v1–v6 (Figma 1:15433): Customer service / Policies / Company info with the Elora labels.
 *  - Elora 7+, Souqify, custom themes: the classic columns + track order / all categories.
 *
 * Titles and labels are static-text keys (__st, resolved per locale when seeded); a link
 * without `label` shows its page's own title.
 */
final class StoreMenuDefaults
{
    /**
     * @return array{columns: list<array{key: string, title: string, links: list<array{page?: string, builtin?: BuiltinStoreLink, label?: string}>}>, legal: list<array{page?: string, builtin?: BuiltinStoreLink, label?: string}>}
     */
    public static function for(ResolvedThemeData $theme): array
    {
        if ($theme->family === ThemeFamily::Ecommet && ! $theme->isCustom()) {
            return self::ecommet();
        }

        if ($theme->family === ThemeFamily::Elora && ! $theme->isCustom() && in_array($theme->variant, [1, 2, 3, 4, 5, 6], true)) {
            return self::eloraV1();
        }

        return self::classic();
    }

    /**
     * Column (by key) a store page lands in when it is shown in the footer without a chosen
     * column: its Figma group, else the first column.
     *
     * @return list<string> candidate column keys, 'legal' = the bottom bar
     */
    public static function slotKeysFor(?SystemStorePage $page): array
    {
        return match ($page?->footerGroup()) {
            'company' => ['company', 'company_info'],
            'service' => ['service', 'customer_service'],
            'help' => ['help', 'policies'],
            'legal' => ['legal'],
            default => ['company', 'company_info'],
        };
    }

    /**
     * @return array{columns: list<array{key: string, title: string, links: list<array<string, mixed>>}>, legal: list<array<string, mixed>>}
     */
    private static function ecommet(): array
    {
        $page = static fn (SystemStorePage $page): array => ['page' => $page->value];

        return [
            'columns' => [
                ['key' => 'company', 'title' => 'shell.footer.columns.company', 'links' => [
                    $page(SystemStorePage::About), $page(SystemStorePage::Contact), $page(SystemStorePage::Careers), $page(SystemStorePage::Press),
                ]],
                ['key' => 'service', 'title' => 'shell.footer.columns.service', 'links' => [
                    $page(SystemStorePage::Returns), $page(SystemStorePage::IntellectualProperty), $page(SystemStorePage::Shipping), $page(SystemStorePage::ReportActivity),
                ]],
                ['key' => 'help', 'title' => 'shell.footer.columns.help', 'links' => [
                    $page(SystemStorePage::SafetyCenter), $page(SystemStorePage::PurchaseProtection), $page(SystemStorePage::Partner),
                    ['builtin' => BuiltinStoreLink::Sitemap, 'label' => 'shell.footer.sitemap'],
                ]],
            ],
            'legal' => [
                $page(SystemStorePage::Terms), $page(SystemStorePage::Privacy), $page(SystemStorePage::PrivacyChoices),
                ['builtin' => BuiltinStoreLink::Support, 'label' => 'shell.footer.support'],
                $page(SystemStorePage::Faq),
            ],
        ];
    }

    /**
     * @return array{columns: list<array{key: string, title: string, links: list<array<string, mixed>>}>, legal: list<array<string, mixed>>}
     */
    private static function eloraV1(): array
    {
        $page = static fn (SystemStorePage $page, string $label): array => ['page' => $page->value, 'label' => 'elora.footer.'.$label];

        return [
            'columns' => [
                ['key' => 'customer_service', 'title' => 'elora.footer.customer_service', 'links' => [
                    $page(SystemStorePage::Returns, 'returns'), $page(SystemStorePage::IntellectualProperty, 'intellectual_property'),
                    $page(SystemStorePage::Shipping, 'shipping_info'), $page(SystemStorePage::ReportActivity, 'report_activity'),
                ]],
                ['key' => 'policies', 'title' => 'elora.footer.policies', 'links' => [
                    $page(SystemStorePage::Shipping, 'shipping'), $page(SystemStorePage::PurchaseProtection, 'payment'), $page(SystemStorePage::Privacy, 'privacy'),
                ]],
                ['key' => 'company_info', 'title' => 'elora.footer.company_info', 'links' => [
                    $page(SystemStorePage::About, 'about'), $page(SystemStorePage::Contact, 'contact'), $page(SystemStorePage::Faq, 'faqs'),
                ]],
            ],
            'legal' => [
                $page(SystemStorePage::Terms, 'terms'), $page(SystemStorePage::Privacy, 'privacy_policy'), $page(SystemStorePage::PrivacyChoices, 'privacy_choices'),
                ['builtin' => BuiltinStoreLink::Support, 'label' => 'elora.footer.support'],
                $page(SystemStorePage::Faq, 'faq'),
            ],
        ];
    }

    /**
     * @return array{columns: list<array{key: string, title: string, links: list<array<string, mixed>>}>, legal: list<array<string, mixed>>}
     */
    private static function classic(): array
    {
        $page = static fn (SystemStorePage $page): array => ['page' => $page->value];

        return [
            'columns' => [
                ['key' => 'company', 'title' => 'shell.footer.columns.company', 'links' => [$page(SystemStorePage::About), $page(SystemStorePage::Contact)]],
                ['key' => 'service', 'title' => 'shell.footer.columns.service', 'links' => [$page(SystemStorePage::Returns), $page(SystemStorePage::Shipping)]],
                ['key' => 'help', 'title' => 'shell.footer.columns.help', 'links' => [
                    $page(SystemStorePage::Faq),
                    ['builtin' => BuiltinStoreLink::TrackOrder, 'label' => 'shell.footer.track_order'],
                    ['builtin' => BuiltinStoreLink::Categories, 'label' => 'shell.footer.all_categories'],
                ]],
            ],
            'legal' => [$page(SystemStorePage::Terms), $page(SystemStorePage::Privacy)],
        ];
    }
}
