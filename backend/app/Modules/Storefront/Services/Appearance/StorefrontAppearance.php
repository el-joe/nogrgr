<?php

namespace App\Modules\Storefront\Services\Appearance;

use App\Modules\Catalog\Enums\StoreCategorySource;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Support\StoreCategoryRef;
use App\Modules\Platform\DTOs\Logo\LogoSettingsData;
use App\Modules\Platform\DTOs\Logo\StoreLogoView;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Modules\Storefront\DTOs\Appearance\AppearanceColorsData;
use App\Modules\Storefront\DTOs\Appearance\FooterSettingsData;
use App\Modules\Storefront\DTOs\Appearance\PromoBarData;
use App\Modules\Storefront\Enums\BuiltinStoreLink;
use App\Modules\Storefront\Enums\MenuLinkPlacement;
use App\Modules\Storefront\Enums\MenuLinkTarget;
use App\Modules\Storefront\Models\StoreMenuColumn;
use App\Modules\Storefront\Models\StoreMenuLink;
use App\Modules\Storefront\Models\StorePage;
use App\Modules\Storefront\Models\StoreSocialLink;
use App\Modules\Storefront\Repositories\Contracts\StoreMenuColumnRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreMenuLinkRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StorePageRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreSocialLinkRepositoryContract;
use App\Modules\Storefront\Services\Catalog\CategoryCatalog;
use App\Modules\Storefront\Services\Menus\StoreMenuService;
use App\Modules\Storefront\Support\StorefrontTheme;
use App\Modules\Storefront\Support\StoreOwnCategory;
use App\Shared\Support\Locale;
use Closure;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Storefront reads of the store's appearance (scoped per request): promo bar, store-bar
 * header links, footer menus (Store design › Menus: columns, bottom bar), footer text /
 * social icons, chosen font bundles and the appearance stylesheet URL. Menu links resolve
 * their target (published page, visible category, active product, built-in page) and are
 * skipped when it is gone. Missing tables (store not migrated yet) read as defaults.
 */
class StorefrontAppearance
{
    /** Request + store the memoised values belong to (a long-lived container serves many). */
    private ?string $scope = null;

    private ?AppearanceColorsData $colors = null;

    private ?PromoBarData $promo = null;

    private ?FooterSettingsData $footer = null;

    private ?LogoSettingsData $logoStyle = null;

    /** @var array<string, StoreLogoView> locale => view */
    private array $logoViews = [];

    /**
     * @var array{header: list<array{title: string, url: string, external: bool}>, columns: list<array{key: string, title: string, links: list<array{title: string, url: string, external: bool}>}>, legal: list<array{title: string, url: string, external: bool}>}|null
     */
    private ?array $menu = null;

    /**
     * @var list<array{network: string, label: string, icon: string, url: string}>|null
     */
    private ?array $social = null;

    public function __construct(
        private readonly StoreAppearanceService $appearance,
        private readonly StoreMenuLinkRepositoryContract $links,
        private readonly StoreMenuColumnRepositoryContract $columns,
        private readonly StorePageRepositoryContract $pages,
        private readonly StoreSocialLinkRepositoryContract $socialLinks,
        private readonly AppearanceStylesheet $stylesheet,
    ) {}

    public function colors(): AppearanceColorsData
    {
        $this->refreshScope();

        return $this->colors ??= $this->safely(fn (): AppearanceColorsData => $this->appearance->colors(), new AppearanceColorsData);
    }

    public function promo(): PromoBarData
    {
        $this->refreshScope();

        return $this->promo ??= $this->safely(fn (): PromoBarData => $this->appearance->promo(), new PromoBarData);
    }

    public function logoStyle(): LogoSettingsData
    {
        $this->refreshScope();

        return $this->logoStyle ??= $this->safely(fn (): LogoSettingsData => app(StoreSettingsService::class)->logoSettings(), new LogoSettingsData);
    }

    /**
     * What the logo slots show for the current language (text wordmark, image or the
     * store name).
     */
    public function logo(): StoreLogoView
    {
        $this->refreshScope();
        $locale = app()->getLocale();
        $name = StorefrontTheme::storeName();

        return $this->logoViews[$locale] ??= $this->safely(fn (): StoreLogoView => app(StoreSettingsService::class)->logoView($name, $locale), new StoreLogoView(StoreLogoView::NAME, $name));
    }

    public function footer(): FooterSettingsData
    {
        $this->refreshScope();

        return $this->footer ??= $this->safely(fn (): FooterSettingsData => $this->appearance->footer(), new FooterSettingsData);
    }

    /**
     * Visible promo line for the current language, or null.
     *
     * @return array{text: string, url: string|null, external: bool}|null
     */
    public function promoBar(): ?array
    {
        $promo = $this->promo();

        if (! $promo->isVisible()) {
            return null;
        }

        return [
            'text' => (string) $promo->textFor(app()->getLocale()),
            'url' => $promo->link !== null ? $this->href($promo->link) : null,
            'external' => $promo->link !== null && $this->isExternal($promo->link),
        ];
    }

    /**
     * @return list<array{title: string, url: string, external: bool}>
     */
    public function headerLinks(): array
    {
        return $this->menu()['header'];
    }

    /**
     * Footer link columns (Store design › Menus) with at least one live link.
     *
     * @return list<array{key: string, title: string, links: list<array{title: string, url: string, external: bool}>}>
     */
    public function footerColumns(): array
    {
        return $this->menu()['columns'];
    }

    /**
     * Footer bottom-bar links.
     *
     * @return list<array{title: string, url: string, external: bool}>
     */
    public function legalLinks(): array
    {
        return $this->menu()['legal'];
    }

    /**
     * @return list<array{network: string, label: string, icon: string, url: string}>
     */
    public function socialLinks(): array
    {
        if (! $this->footer()->showSocial) {
            return [];
        }

        $this->refreshScope();

        return $this->social ??= $this->safely(fn (): array => $this->socialLinks->ordered(activeOnly: true)
            ->map(static fn (StoreSocialLink $link): array => [
                'network' => $link->network->value,
                'label' => $link->network->label(),
                'icon' => $link->network->icon(),
                'url' => $link->url,
            ])->values()->all(), []);
    }

    public function aboutText(): ?string
    {
        return $this->footer()->aboutFor(app()->getLocale());
    }

    public function copyright(): ?string
    {
        $line = $this->footer()->copyrightFor(app()->getLocale());

        return $line !== null ? str_replace(':year', (string) now()->year, $line) : null;
    }

    /**
     * Vite inputs of the chosen fonts for the page direction.
     *
     * @return list<string>
     */
    public function fontEntries(): array
    {
        $font = Locale::direction() === 'rtl' ? $this->colors()->fontRtl : $this->colors()->fontLtr;
        $entries = $font !== null ? [$font->cssEntry()] : [];
        $logo = $this->logo();

        if ($logo->isText() && $logo->font !== null) {
            $entries[] = $logo->font->cssEntry();
        }

        return $entries;
    }

    public function css(string $family): string
    {
        return $this->stylesheet->build($family, $this->colors(), $this->promo(), $this->logo()->isText() ? $this->logoStyle() : null);
    }

    /**
     * Versioned URL of the appearance stylesheet, or null when the store uses the theme
     * defaults (no colour / font change and no promo bar).
     */
    public function stylesheetUrl(string $family): ?string
    {
        $colors = $this->colors();

        if (($colors->isDefault() && ! $this->promo()->isVisible() && ! $this->logo()->isText()) || ! Route::has('storefront.appearance.css')) {
            return null;
        }

        return route('storefront.appearance.css', ['family' => $family, 'v' => substr(sha1($this->css($family)), 0, 12)]);
    }

    /**
     * @return array{header: list<array{title: string, url: string, external: bool}>, columns: list<array{key: string, title: string, links: list<array{title: string, url: string, external: bool}>}>, legal: list<array{title: string, url: string, external: bool}>}
     */
    private function menu(): array
    {
        $this->refreshScope();

        if ($this->menu !== null) {
            return $this->menu;
        }

        $empty = ['header' => [], 'columns' => [], 'legal' => []];

        // Stores from before editable footers get their theme footer on first read.
        $this->safely(fn (): bool => app(StoreMenuService::class)->ensureDefaults(), false);

        return $this->menu = $this->safely(function () use ($empty): array {
            $rows = $this->links->query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
            $resolve = $this->resolver($rows);
            $menu = $empty;
            $byColumn = [];

            foreach ($rows as $link) {
                /** @var StoreMenuLink $link */
                $item = $resolve($link);

                if ($item === null) {
                    continue;
                }

                match ($link->placement) {
                    MenuLinkPlacement::Header => $menu['header'][] = $item,
                    MenuLinkPlacement::Legal => $menu['legal'][] = $item,
                    MenuLinkPlacement::Footer => $link->column_id !== null ? $byColumn[$link->column_id][] = $item : null,
                };
            }

            foreach ($this->columns->query()->orderBy('sort_order')->orderBy('id')->get() as $column) {
                /** @var StoreMenuColumn $column */
                if (($byColumn[$column->id] ?? []) !== []) {
                    $menu['columns'][] = ['key' => (string) ($column->key ?? 'column-'.$column->id), 'title' => (string) $column->title, 'links' => $byColumn[$column->id]];
                }
            }

            return $menu;
        }, $empty);
    }

    /**
     * Link → storefront item resolver for these rows (one query per target kind).
     *
     * @param  iterable<StoreMenuLink>  $rows
     * @return Closure(StoreMenuLink): (array{title: string, url: string, external: bool}|null)
     */
    private function resolver(iterable $rows): Closure
    {
        $refs = [];

        foreach ($rows as $link) {
            $refs[$link->target_type->value][] = (string) $link->target_ref;
        }

        $pages = isset($refs['page']) ? $this->pages->published()->keyBy('id') : collect();
        $categories = isset($refs['category']) ? app(CategoryCatalog::class)->visible() : collect();
        $products = isset($refs['product'])
            ? array_flip(app(StoreProductRepositoryContract::class)->query()->whereKey(array_map('intval', $refs['product']))->where('is_active', true)->pluck('id')->all())
            : [];

        return function (StoreMenuLink $link) use ($pages, $categories, $products): ?array {
            $label = trim((string) $link->label);
            $ref = (string) $link->target_ref;
            [$title, $url] = match ($link->target_type) {
                MenuLinkTarget::Page => ($page = $pages->get((int) $ref)) instanceof StorePage
                    ? [$label ?: (string) $page->title, route('storefront.pages.show', $page->slug)]
                    : [null, null],
                MenuLinkTarget::Category => ($category = $categories->get($this->categoryId($ref))) !== null
                    ? [$label ?: (string) $category->name, route('storefront.category', ['slug' => $category->slug])]
                    : [null, null],
                MenuLinkTarget::Product => isset($products[(int) $ref]) ? [$label, route('storefront.product', ['product' => (int) $ref])] : [null, null],
                MenuLinkTarget::Builtin => ($builtin = BuiltinStoreLink::tryFrom($ref)) !== null ? [$label ?: $builtin->label(), $builtin->url()] : [null, null],
                MenuLinkTarget::Custom => $link->url !== null && $link->url !== '' ? [$label, $this->href($link->url)] : [null, null],
            };

            if ($title === null || $title === '' || $url === null) {
                return null;
            }

            return ['title' => $title, 'url' => $url, 'external' => $link->isExternal()];
        };
    }

    private function categoryId(string $ref): int
    {
        $parsed = StoreCategoryRef::tryParse($ref);

        if ($parsed === null) {
            return 0;
        }

        return $parsed->source === StoreCategorySource::Store ? StoreOwnCategory::idFor($parsed->id) : $parsed->id;
    }

    private function refreshScope(): void
    {
        $scope = spl_object_id(request()).'|'.(tenancy()->initialized ? (string) tenant()?->getTenantKey() : '');

        if ($scope !== $this->scope) {
            $this->scope = $scope;
            $this->colors = $this->promo = $this->footer = $this->logoStyle = null;
            $this->logoViews = [];
            $this->menu = $this->social = null;
        }
    }

    private function href(string $url): string
    {
        return $this->isExternal($url) ? $url : url($url);
    }

    private function isExternal(string $url): bool
    {
        return preg_match('#^https?://#i', $url) === 1;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $read
     * @param  T  $fallback
     * @return T
     */
    private function safely(callable $read, mixed $fallback): mixed
    {
        if (! tenancy()->initialized) {
            return $fallback;
        }

        try {
            return $read();
        } catch (Throwable $exception) {
            report($exception);

            return $fallback;
        }
    }
}
