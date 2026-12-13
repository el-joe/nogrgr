<?php

namespace App\Modules\Storefront\Services\Menus;

use App\Modules\Catalog\DTOs\Vendor\StoreCategoryRow;
use App\Modules\Catalog\Services\Vendor\StoreTaxonomyReader;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Modules\Storefront\DTOs\Appearance\MenuColumnData;
use App\Modules\Storefront\DTOs\Appearance\MenuLinkData;
use App\Modules\Storefront\Enums\BuiltinStoreLink;
use App\Modules\Storefront\Enums\FooterColumn;
use App\Modules\Storefront\Enums\MenuLinkPlacement;
use App\Modules\Storefront\Enums\MenuLinkTarget;
use App\Modules\Storefront\Enums\SystemStorePage;
use App\Modules\Storefront\Models\StoreMenuColumn;
use App\Modules\Storefront\Models\StoreMenuLink;
use App\Modules\Storefront\Models\StorePage;
use App\Modules\Storefront\Repositories\Contracts\StoreMenuColumnRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreMenuLinkRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StorePageRepositoryContract;
use App\Modules\Storefront\Services\Pages\StorePageService;
use App\Modules\Storefront\Services\StoreThemeService;
use App\Modules\Storefront\Support\StoreMenuDefaults;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Store design › Menus (tenant context): header nav links, footer columns with their links
 * and the footer bottom bar. Every theme footer renders from this data (StorefrontAppearance).
 * A store starts with its theme's footer (StoreMenuDefaults, seeded once — ensureDefaults()).
 * A page's "Show in footer" switch is kept in step with the footer links pointing at it.
 */
class StoreMenuService
{
    public const MAX_HEADER_LINKS = 8;

    public const MAX_COLUMN_LINKS = 24;

    public const MAX_LEGAL_LINKS = 12;

    public const MAX_COLUMNS = 6;

    /** Page-form footer slot of the bottom bar (other slots are column ids). */
    public const LEGAL_SLOT = 'legal';

    public function __construct(
        private readonly StoreMenuColumnRepositoryContract $columns,
        private readonly StoreMenuLinkRepositoryContract $links,
        private readonly StorePageRepositoryContract $pages,
        private readonly StoreSettingsService $settings,
    ) {}

    /**
     * Seeds the theme's default footer once per store (idempotent: a settings stamp, set
     * even when the store later deletes every column). Old custom footer links (columns
     * company / service / help) move into the matching seeded column.
     *
     * @return bool seeded now
     */
    public function ensureDefaults(?string $storeName = null): bool
    {
        if ($this->settings->timestamp(StoreSettingKey::MenusSeededAt) !== null) {
            return false;
        }

        $key = 'store-menus-seed:'.(tenancy()->initialized ? (string) tenant()?->getTenantKey() : 'central');

        return (bool) Cache::lock($key, 30)->block(10, function () use ($storeName): bool {
            if ($this->settings->timestamp(StoreSettingKey::MenusSeededAt) !== null) {
                return false;
            }

            DB::transaction(function () use ($storeName): void {
                $this->seed($storeName);
                $this->settings->stamp(StoreSettingKey::MenusSeededAt);
            });

            return true;
        });
    }

    /**
     * "Restore the theme footer": removes every footer column, footer and bottom-bar link,
     * then seeds the current theme's footer again. Header links are kept.
     */
    public function resetFooter(): void
    {
        DB::transaction(function (): void {
            $this->links->query()->where('placement', '!=', MenuLinkPlacement::Header->value)->delete();
            $this->columns->query()->delete();
            $this->seed(null, withLegacy: false);
            $this->settings->stamp(StoreSettingKey::MenusSeededAt);
        });
    }

    /**
     * @return Collection<int, StoreMenuColumn>
     */
    public function footerColumns(): Collection
    {
        return $this->columns->ordered();
    }

    /**
     * @return Collection<int, StoreMenuLink>
     */
    public function links(MenuLinkPlacement $placement): Collection
    {
        return $this->links->forPlacement($placement);
    }

    public function findColumn(int $id): StoreMenuColumn
    {
        /** @var StoreMenuColumn $column */
        $column = $this->columns->findOrFail($id);

        return $column;
    }

    public function createColumn(MenuColumnData $data): StoreMenuColumn
    {
        if ($this->columns->query()->count() >= self::MAX_COLUMNS) {
            throw ValidationException::withMessages(['title' => __('content::store_menus.columns.limit', ['max' => self::MAX_COLUMNS])]);
        }

        /** @var StoreMenuColumn $column */
        $column = $this->columns->create(['title' => $data->title, 'sort_order' => $this->columns->nextSortOrder()]);

        return $column;
    }

    public function updateColumn(StoreMenuColumn $column, MenuColumnData $data): StoreMenuColumn
    {
        $column->replaceTranslations('title', $data->title);
        $column->save();

        return $column;
    }

    /**
     * @param  list<int>  $ids
     */
    public function reorderColumns(array $ids): void
    {
        $this->columns->reorder($ids);
    }

    public function deleteColumn(StoreMenuColumn $column): void
    {
        $pageIds = $column->links()->getQuery()->where('target_type', MenuLinkTarget::Page->value)->pluck('target_ref')->all();

        DB::transaction(function () use ($column, $pageIds): void {
            $column->links()->getQuery()->delete();
            $this->columns->delete($column);
            $this->refreshPageFlags($pageIds);
        });
    }

    public function findLink(int $id): StoreMenuLink
    {
        /** @var StoreMenuLink $link */
        $link = $this->links->findOrFail($id);

        return $link;
    }

    public function createLink(MenuLinkData $data): StoreMenuLink
    {
        $this->assertRoom($data->placement, $data->columnId);

        /** @var StoreMenuLink $link */
        $link = $this->links->create($this->linkAttributes($data) + [
            'placement' => $data->placement,
            'sort_order' => $this->links->nextSortOrder($data->placement, $data->columnId),
        ]);
        $this->refreshPageFlags([$this->pageRef($link)]);

        return $link;
    }

    public function updateLink(StoreMenuLink $link, MenuLinkData $data): StoreMenuLink
    {
        $previousRef = $this->pageRef($link);
        $moved = $data->placement !== $link->placement || $data->columnId !== $link->column_id;

        if ($moved) {
            $this->assertRoom($data->placement, $data->columnId);
        }

        $attributes = $this->linkAttributes($data);
        $link->replaceTranslations('label', $attributes['label']);
        unset($attributes['label']);

        if ($moved) {
            $attributes['placement'] = $data->placement;
            $attributes['sort_order'] = $this->links->nextSortOrder($data->placement, $data->columnId);
        }

        /** @var StoreMenuLink $updated */
        $updated = $this->links->update($link, $attributes);
        $this->refreshPageFlags([$previousRef, $this->pageRef($updated)]);

        return $updated;
    }

    public function setLinkActive(StoreMenuLink $link, bool $active): void
    {
        $this->links->update($link, ['is_active' => $active]);
        $this->refreshPageFlags([$this->pageRef($link)]);
    }

    /**
     * @param  list<int>  $ids
     */
    public function reorderLinks(MenuLinkPlacement $placement, array $ids, ?int $columnId = null): void
    {
        if ($placement === MenuLinkPlacement::Footer && ($columnId === null || ! $this->columns->query()->whereKey($columnId)->exists())) {
            throw ValidationException::withMessages(['column_id' => __('content::store_menus.links.column_missing')]);
        }

        $this->links->reorder($placement, $ids, $columnId);
    }

    public function deleteLink(StoreMenuLink $link): void
    {
        $this->links->delete($link);
        $this->refreshPageFlags([$this->pageRef($link)]);
    }

    /**
     * Footer slot of a page for its edit form: "legal", a column id, or null (not in the footer).
     */
    public function pageSlot(StorePage $page): ?string
    {
        /** @var StoreMenuLink|null $link */
        $link = $this->pageLinks($page)->first();

        if ($link === null) {
            return null;
        }

        return $link->placement === MenuLinkPlacement::Legal ? self::LEGAL_SLOT : (string) $link->column_id;
    }

    /**
     * Footer slots a page can be shown in: column id => title, "legal" => bottom bar.
     *
     * @return array<string, string>
     */
    public function slotOptions(): array
    {
        $options = [];

        foreach ($this->columns->ordered() as $column) {
            $options[(string) $column->id] = (string) $column->title;
        }

        return $options + [self::LEGAL_SLOT => __('content::store_menus.legal.title')];
    }

    /**
     * Page "Show in footer" (page form / pages list): shows the page in the chosen slot
     * (or its theme-default column), moving its footer link; off removes its footer links.
     */
    public function syncPage(StorePage $page, bool $show, ?string $slot = null): void
    {
        $existing = $this->pageLinks($page);

        if (! $show) {
            foreach ($existing as $link) {
                $this->links->delete($link);
            }

            return;
        }

        [$placement, $columnId] = $this->resolveSlot($slot, $page, $existing->first());

        if ($placement === null) {
            return;
        }

        /** @var StoreMenuLink|null $link */
        $link = $existing->first(fn (StoreMenuLink $link): bool => $link->placement === $placement && $link->column_id === $columnId) ?? $existing->first();

        if ($link === null) {
            $this->links->create([
                'placement' => $placement,
                'column_id' => $columnId,
                'target_type' => MenuLinkTarget::Page,
                'target_ref' => (string) $page->id,
                'is_active' => true,
                'sort_order' => $this->links->nextSortOrder($placement, $columnId),
            ]);

            return;
        }

        $moved = $link->placement !== $placement || $link->column_id !== $columnId;
        $this->links->update($link, ['is_active' => true] + ($moved ? [
            'placement' => $placement,
            'column_id' => $columnId,
            'sort_order' => $this->links->nextSortOrder($placement, $columnId),
        ] : []));
    }

    public function forgetPage(StorePage $page): void
    {
        foreach ($this->links->forTarget(MenuLinkTarget::Page, (string) $page->id) as $link) {
            $this->links->delete($link);
        }
    }

    /**
     * Choices of the link form: store pages, categories and built-in pages.
     *
     * @return array{pages: array<string, string>, categories: array<string, string>, builtins: array<string, string>}
     */
    public function targetOptions(): array
    {
        $pages = [];

        foreach ($this->pages->query()->orderBy('sort_order')->orderBy('id')->get() as $page) {
            /** @var StorePage $page */
            $pages[(string) $page->id] = (string) ($page->title ?: $page->slug).($page->is_active ? '' : ' · '.__('content::store_menus.links.unpublished'));
        }

        $categories = [];

        try {
            foreach (app(StoreTaxonomyReader::class)->categories(visibleOnly: true) as $row) {
                /** @var StoreCategoryRow $row */
                $categories[$row->ref->key()] = $row->path;
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return ['pages' => $pages, 'categories' => $categories, 'builtins' => BuiltinStoreLink::options()];
    }

    /**
     * @return Collection<int, StoreMenuLink>
     */
    private function pageLinks(StorePage $page): Collection
    {
        return $this->links->forTarget(MenuLinkTarget::Page, (string) $page->id)
            ->filter(static fn (StoreMenuLink $link): bool => $link->placement->inFooter())
            ->values();
    }

    /**
     * @return array{0: MenuLinkPlacement|null, 1: int|null}
     */
    private function resolveSlot(?string $slot, StorePage $page, ?StoreMenuLink $current): array
    {
        if ($slot === self::LEGAL_SLOT) {
            return [MenuLinkPlacement::Legal, null];
        }

        if ($slot !== null && ctype_digit($slot) && $this->columns->query()->whereKey((int) $slot)->exists()) {
            return [MenuLinkPlacement::Footer, (int) $slot];
        }

        if ($current !== null) {
            return [$current->placement, $current->column_id];
        }

        $columns = $this->columns->ordered();

        foreach (StoreMenuDefaults::slotKeysFor(SystemStorePage::tryFrom((string) $page->slug)) as $key) {
            if ($key === self::LEGAL_SLOT) {
                return [MenuLinkPlacement::Legal, null];
            }

            if (($column = $columns->firstWhere('key', $key)) !== null) {
                return [MenuLinkPlacement::Footer, $column->id];
            }
        }

        $first = $columns->first();

        return $first !== null ? [MenuLinkPlacement::Footer, $first->id] : [MenuLinkPlacement::Legal, null];
    }

    /**
     * Keeps StorePage::show_in_footer = "an active footer / bottom-bar link points at it".
     *
     * @param  list<string|null>  $refs  page ids
     */
    private function refreshPageFlags(array $refs): void
    {
        foreach (array_unique(array_filter($refs, static fn (?string $ref): bool => $ref !== null && ctype_digit($ref))) as $ref) {
            /** @var StorePage|null $page */
            $page = $this->pages->query()->find((int) $ref);

            if ($page === null) {
                continue;
            }

            $shown = $this->links->query()
                ->where('target_type', MenuLinkTarget::Page->value)->where('target_ref', $ref)
                ->where('placement', '!=', MenuLinkPlacement::Header->value)->where('is_active', true)
                ->exists();

            if ($page->show_in_footer !== $shown) {
                $this->pages->update($page, ['show_in_footer' => $shown]);
            }
        }
    }

    private function pageRef(StoreMenuLink $link): ?string
    {
        return $link->target_type === MenuLinkTarget::Page ? $link->target_ref : null;
    }

    private function assertRoom(MenuLinkPlacement $placement, ?int $columnId): void
    {
        if ($placement === MenuLinkPlacement::Footer && ($columnId === null || ! $this->columns->query()->whereKey($columnId)->exists())) {
            throw ValidationException::withMessages(['column_id' => __('content::store_menus.links.column_missing')]);
        }

        $limit = match ($placement) {
            MenuLinkPlacement::Header => self::MAX_HEADER_LINKS,
            MenuLinkPlacement::Footer => self::MAX_COLUMN_LINKS,
            MenuLinkPlacement::Legal => self::MAX_LEGAL_LINKS,
        };
        $count = $this->links->query()->where('placement', $placement->value)
            ->when($placement === MenuLinkPlacement::Footer, fn ($query) => $query->where('column_id', $columnId))
            ->count();

        if ($count >= $limit) {
            throw ValidationException::withMessages(['label' => __('content::store_menus.links.limit', ['max' => $limit])]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function linkAttributes(MenuLinkData $data): array
    {
        $label = $data->label;

        // Built-in pages without a label keep their name in every language.
        if ($data->targetType === MenuLinkTarget::Builtin && $label === [] && ($builtin = BuiltinStoreLink::tryFrom((string) $data->targetRef)) !== null) {
            foreach (StorePageService::LOCALES as $locale) {
                $label[$locale] = __(BuiltinStoreLink::translationKey().'.'.$builtin->value, [], $locale);
            }
        }

        return [
            'label' => $label,
            'target_type' => $data->targetType,
            'target_ref' => $data->targetType === MenuLinkTarget::Custom ? null : $data->targetRef,
            'url' => $data->targetType === MenuLinkTarget::Custom ? $data->url : null,
            'column_id' => $data->placement === MenuLinkPlacement::Footer ? $data->columnId : null,
            'footer_column' => null,
            'is_active' => $data->isActive,
        ];
    }

    /**
     * Seeds the theme footer: columns, their links (pages the store shows in its footer,
     * built-in pages) and the bottom bar, plus the store's custom footer pages and its old
     * per-column custom links.
     */
    private function seed(?string $storeName, bool $withLegacy = true): void
    {
        $storeName ??= (string) (tenant()?->getAttribute('name') ?? '');
        $preset = StoreMenuDefaults::for(app(StoreThemeService::class)->resolveBuiltIn(null));
        $pages = $this->pages->query()->where('show_in_footer', true)->get()->keyBy('slug');
        $text = static fn (string $key): array => array_combine(StorePageService::LOCALES, array_map(static fn (string $locale): string => (string) __st($key, ['name' => $storeName], $locale), StorePageService::LOCALES));
        $used = [];

        $add = function (array $spec, MenuLinkPlacement $placement, ?int $columnId, int $order) use ($pages, $text, &$used): bool {
            if (isset($spec['page'])) {
                $page = $pages->get($spec['page']);

                if (! $page instanceof StorePage) {
                    return false;
                }

                $used[$page->id] = true;
                $target = [MenuLinkTarget::Page, (string) $page->id];
            } else {
                $target = [MenuLinkTarget::Builtin, $spec['builtin']->value];
            }

            $this->links->create([
                'placement' => $placement,
                'column_id' => $columnId,
                'target_type' => $target[0],
                'target_ref' => $target[1],
                'label' => isset($spec['label']) ? $text($spec['label']) : null,
                'is_active' => true,
                'sort_order' => $order,
            ]);

            return true;
        };

        $columnIds = [];

        foreach ($preset['columns'] as $index => $spec) {
            /** @var StoreMenuColumn $column */
            $column = $this->columns->create(['key' => $spec['key'], 'title' => $text($spec['title']), 'sort_order' => $index + 1]);
            $columnIds[$spec['key']] = $column->id;
            $order = 0;

            foreach ($spec['links'] as $link) {
                $order += $add($link, MenuLinkPlacement::Footer, $column->id, $order + 1) ? 1 : 0;
            }
        }

        $order = 0;

        foreach ($preset['legal'] as $link) {
            $order += $add($link, MenuLinkPlacement::Legal, null, $order + 1) ? 1 : 0;
        }

        $firstColumn = reset($columnIds) ?: null;
        $columnFor = static function (array $keys) use ($columnIds, $firstColumn): ?int {
            foreach ($keys as $key) {
                if (isset($columnIds[$key])) {
                    return $columnIds[$key];
                }
            }

            return $firstColumn;
        };

        // The store's own (custom) pages shown in the footer. System pages the theme footer
        // never listed stay out, and their "Show in footer" switch is turned off below.
        foreach ($pages as $page) {
            if (! isset($used[$page->id]) && SystemStorePage::tryFrom((string) $page->slug) === null) {
                $columnId = $columnFor(StoreMenuDefaults::slotKeysFor(null));

                if ($columnId !== null) {
                    $this->links->create([
                        'placement' => MenuLinkPlacement::Footer, 'column_id' => $columnId, 'target_type' => MenuLinkTarget::Page,
                        'target_ref' => (string) $page->id, 'is_active' => true, 'sort_order' => $this->links->nextSortOrder(MenuLinkPlacement::Footer, $columnId),
                    ]);
                }
            }
        }

        $this->refreshPageFlags($pages->pluck('id')->map(static fn (int $id): string => (string) $id)->all());

        if (! $withLegacy) {
            return;
        }

        // Custom footer links made before columns existed (Appearance › Footer, VEN-034e).
        foreach ($this->links->query()->where('placement', MenuLinkPlacement::Footer->value)->whereNull('column_id')->orderBy('sort_order')->orderBy('id')->get() as $legacy) {
            /** @var StoreMenuLink $legacy */
            $keys = match ($legacy->footer_column) {
                FooterColumn::Service => ['service', 'customer_service'],
                FooterColumn::Help => ['help', 'policies'],
                default => ['company', 'company_info'],
            };
            $columnId = $columnFor($keys);

            if ($columnId !== null) {
                $this->links->update($legacy, ['column_id' => $columnId, 'target_type' => MenuLinkTarget::Custom, 'sort_order' => $this->links->nextSortOrder(MenuLinkPlacement::Footer, $columnId)]);
            }
        }
    }
}
