<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\DTOs\AttributeData;
use App\Modules\Catalog\DTOs\AttributeOptionData;
use App\Modules\Catalog\Models\Attribute;
use App\Modules\Catalog\Models\AttributeOption;
use App\Modules\Catalog\Repositories\Contracts\AttributeRepositoryContract;
use App\Modules\Catalog\Support\CatalogLocales;
use App\Shared\Services\BaseService;
use DomainException;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Variant attributes (ADM-015 / 015a): name, display type and the ordered, translated
 * options repeater. Options used by a variant cannot be removed (deactivate them), and
 * an attribute used by products cannot be deleted.
 */
class AttributeService extends BaseService
{
    /** Rows per page: every row posts about 6 fields and PHP accepts 1000 per request (max_input_vars). */
    private const OPTIONS_PER_PAGE = 50;

    public function __construct(
        private readonly AttributeRepositoryContract $attributes,
        private readonly CatalogLocales $locales,
    ) {}

    public function count(): int
    {
        return $this->attributes->query()->count();
    }

    /**
     * @return array{products: int, variants: int}
     */
    public function usage(Attribute $attribute): array
    {
        return $this->attributes->usage($attribute);
    }

    /**
     * One page of the options repeater.
     *
     * @return LengthAwarePaginator<int, AttributeOption>
     */
    public function optionsPage(Attribute $attribute, ?string $term): LengthAwarePaginator
    {
        return $this->attributes->searchOptions($attribute, $term)->paginate(self::OPTIONS_PER_PAGE)->withQueryString();
    }

    /**
     * Ids among the given options that variants use (locked rows of the repeater).
     *
     * @param  list<int>  $optionIds
     * @return list<int>
     */
    public function lockedOptionIds(array $optionIds): array
    {
        return $this->attributes->optionsInUse($optionIds);
    }

    public function create(AttributeData $data): Attribute
    {
        return $this->transaction(function () use ($data): Attribute {
            $attribute = $this->attributes->create([
                ...$this->columns($data),
                'sort_order' => $this->attributes->nextSortOrder(),
            ]);
            $this->syncOptions($attribute, $data);

            return $attribute->load('options');
        }, $this->connection());
    }

    public function update(Attribute $attribute, AttributeData $data): Attribute
    {
        return $this->transaction(function () use ($attribute, $data): Attribute {
            $this->attributes->update($attribute, $this->columns($data));
            $this->syncOptions($attribute, $data);

            return $attribute;
        }, $this->connection());
    }

    public function delete(Attribute $attribute): void
    {
        if ($this->attributes->usage($attribute)['products'] > 0) {
            throw new DomainException(__('catalog::attributes.delete_in_use', ['name' => $attribute->name]));
        }

        $this->transaction(function () use ($attribute): void {
            $this->attributes->deleteOptions($attribute, array_map('intval', $attribute->options()->pluck('id')->all()));
            $this->attributes->delete($attribute);
        }, $this->connection());
    }

    /**
     * Saves the posted rows and deletes only the options removed on purpose: options that
     * were not posted (other pages, a cut-off request) are never touched.
     */
    private function syncOptions(Attribute $attribute, AttributeData $data): void
    {
        $ids = array_values(array_filter(array_map(static fn (AttributeOptionData $option): ?int => $option->id, $data->options)));
        $existing = $attribute->options()->whereKey($ids)->get()->keyBy('id');

        if ($existing->count() !== count($ids)) {
            throw new DomainException(__('catalog::attributes.option_unknown'));
        }

        $removed = array_values(array_diff($data->removedOptionIds, $ids));
        $locked = $this->attributes->optionsInUse($removed);

        if ($locked !== []) {
            throw new DomainException(__('catalog::attributes.option_in_use', [
                'name' => (string) $attribute->options()->find($locked[0])?->name,
            ]));
        }

        $isPart = $attribute->options()->whereKeyNot([...$ids, ...$removed])->exists();

        if (! $isPart && $data->options === []) {
            throw new DomainException(__('catalog::attributes.options_empty'));
        }

        // A part of the options keeps its own places (in the posted order); new ones go last.
        $places = $isPart ? $existing->pluck('sort_order')->sort()->values()->all() : [];
        $last = $isPart ? (int) $attribute->options()->max('sort_order') : 0;

        foreach (array_values($data->options) as $position => $option) {
            $values = [
                'name' => $this->locales->forStorage($option->name),
                'swatch' => $data->displayType->usesSwatch() ? $option->swatch : null,
                'is_active' => $option->isActive,
                'sort_order' => match (true) {
                    ! $isPart => $position,
                    $option->id !== null => array_shift($places),
                    default => ++$last,
                },
            ];

            if ($option->id !== null) {
                $this->attributes->updateOption($existing->get($option->id), $values);
            } else {
                $this->attributes->createOption($attribute, $values);
            }
        }

        $this->attributes->deleteOptions($attribute, $removed);
    }

    /**
     * @return array<string, mixed>
     */
    private function columns(AttributeData $data): array
    {
        return [
            'name' => $this->locales->forStorage($data->name),
            'display_type' => $data->displayType,
            'status' => $data->status,
        ];
    }

    private function connection(): ?string
    {
        return (new Attribute)->getConnectionName();
    }
}
