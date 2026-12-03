<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support\DemoCatalog;

use Generator;
use RuntimeException;

/**
 * Reads database/seed-data/demo-catalog.json and deterministically expands it into
 * products and image jobs. Shared by `demo:images:generate` and the demo seeders so
 * both always agree on slugs, SKUs, image keys and gallery keys.
 */
final class DemoCatalog
{
    /** @var array<string, mixed> */
    private array $data;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $categoryIndex = null;

    public function __construct(?string $path = null)
    {
        $path ??= database_path('seed-data/demo-catalog.json');

        if (! is_file($path)) {
            throw new RuntimeException("Demo catalog blueprint not found: {$path}");
        }

        $this->data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    public function raw(): array
    {
        return $this->data;
    }

    /** @return list<array<string, mixed>> Parents first, then subs (each has slug, parent, en, ar, sort, image key). */
    public function categories(): array
    {
        return array_map(fn (array $c) => $c + ['image' => 'categories/'.$c['slug']], $this->data['categories']);
    }

    /** @return list<array<string, mixed>> */
    public function brands(): array
    {
        return array_map(fn (array $b) => $b + ['image' => 'brands/'.$b['slug']], $this->data['brands']);
    }

    /** @return list<array<string, mixed>> */
    public function banners(): array
    {
        return array_map(fn (array $b) => $b + ['image' => 'banners/'.$b['key']], $this->data['banners']);
    }

    /** @return list<array<string, mixed>> */
    public function archetypes(): array
    {
        return $this->data['archetypes'];
    }

    /**
     * Every distinct product image key (archetype x look) with its gallery keys.
     *
     * @return Generator<string, array{archetype: array<string, mixed>, look: array<string, mixed>, gallery: list<string>}>
     */
    public function productImages(): Generator
    {
        foreach ($this->data['archetypes'] as $a) {
            foreach ($this->data['look_sets'][$a['looks']] as $look) {
                $key = $a['key'].'-'.$look['key'];

                yield $key => ['archetype' => $a, 'look' => $look, 'gallery' => $this->galleryKeys($key)];
            }
        }
    }

    /** @return list<string> extra image keys (key-2, key-3) for about 20 % of image keys */
    public function galleryKeys(string $imageKey): array
    {
        $img = $this->data['image'];

        if (crc32('g'.$imageKey) % 100 >= (int) round($img['gallery_ratio'] * 100)) {
            return [];
        }

        $extra = 1 + crc32('n'.$imageKey) % (int) $img['gallery_extra_max'];

        return array_map(fn (int $i) => $imageKey.'-'.($i + 1), range(1, $extra));
    }

    /**
     * Deterministic product list. Prices are USD minor units (cents).
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function products(): Generator
    {
        $perArch = (int) $this->data['expansion']['brands_per_archetype'];
        $byGroup = [];

        foreach ($this->data['brands'] as $b) {
            $byGroup[$b['group']][] = $b;
        }

        foreach ($this->data['archetypes'] as $ai => $a) {
            $group = $byGroup[$a['brand_group']];
            $offset = crc32($a['key']) % count($group);

            for ($bi = 0; $bi < $perArch; $bi++) {
                $brand = $group[($offset + $bi * 2) % count($group)];

                foreach ($this->data['look_sets'][$a['looks']] as $li => $look) {
                    foreach ($this->data['model_sets'][$a['models']] as $mi => $model) {
                        $slug = "{$brand['slug']}-{$a['key']}-{$look['key']}-{$model['key']}";
                        $frac = (crc32($a['key'].$brand['slug']) % 1000) / 1000;
                        $usd = ($a['price_min'] + ($a['price_max'] - $a['price_min']) * (0.12 + 0.7 * $frac)) * $brand['tier'] * $model['mult'];
                        $minor = $usd < 10 ? (int) (round($usd * 4) * 25) : (int) ((round($usd) - 0.01) * 100);
                        $imageKey = $a['key'].'-'.$look['key'];
                        $std = $a['models'] === 'std' && $model['key'] === 'standard';
                        $hash = crc32($slug);

                        yield [
                            'sku' => sprintf('DM-%03d-%d%d%d', $ai + 1, $bi + 1, $li + 1, $mi + 1),
                            'slug' => $slug,
                            'category' => $a['category'],
                            'archetype' => $a['key'],
                            'brand' => $brand['slug'],
                            'name_en' => "{$brand['en']} {$a['en']} - {$look['en']}".($std ? '' : ", {$model['en']}"),
                            'name_ar' => "{$a['ar']} {$brand['ar']} - {$look['ar']}".($std ? '' : "، {$model['ar']}"),
                            'look' => $look['key'],
                            'look_en' => $look['en'],
                            'look_ar' => $look['ar'],
                            'model' => $model['key'],
                            'model_en' => $model['en'],
                            'model_ar' => $model['ar'],
                            'price_minor' => max(100, $minor),
                            'compare_at_minor' => $hash % 4 === 0 ? (int) (round($minor * 1.2 / 100) * 100 - 1) : null,
                            'stock' => $hash % 180 + 5,
                            'image' => $imageKey,
                            'gallery' => $this->galleryKeys($imageKey),
                        ];
                    }
                }
            }
        }
    }

    /**
     * Every image the pack needs. group = categories|brands|banners|products.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function imageJobs(?string $only = null): Generator
    {
        $img = $this->data['image'];

        if ($only === null || $only === 'categories') {
            foreach ($this->data['categories'] as $c) {
                yield ['group' => 'categories', 'key' => $c['slug'], 'file' => 'categories/'.$c['slug'].'.avif',
                    'prompt' => $c['image_prompt'].$img['category_suffix'], 'w' => $img['category_gen_size'], 'h' => $img['category_gen_size'],
                    'out_w' => $img['category_out_size'], 'out_h' => $img['category_out_size'], 'alpha' => true];
            }
        }

        if ($only === null || $only === 'brands') {
            foreach ($this->data['brands'] as $b) {
                yield ['group' => 'brands', 'key' => $b['slug'], 'file' => 'brands/'.$b['slug'].'.avif', 'prompt' => $b['logo_prompt'],
                    'w' => $img['brand_gen_size'], 'h' => $img['brand_gen_size'], 'out_w' => $img['brand_out_size'], 'out_h' => $img['brand_out_size'], 'alpha' => false];
            }
        }

        if ($only === null || $only === 'banners') {
            foreach ($this->data['banners'] as $b) {
                yield ['group' => 'banners', 'key' => $b['key'], 'file' => 'banners/'.$b['key'].'.avif', 'prompt' => $b['prompt'],
                    'w' => $b['gen'][0], 'h' => $b['gen'][1], 'out_w' => $b['out'][0], 'out_h' => $b['out'][1], 'alpha' => false];
            }
        }

        if ($only === null || $only === 'products') {
            $size = (int) $img['product_gen_size'];

            foreach ($this->productImages() as $key => $p) {
                $base = $img['product_prefix'].$p['archetype']['subject'].', '.$p['look']['prompt'].$img['product_suffix'];

                yield ['group' => 'products', 'key' => $key, 'file' => "products/{$key}.avif", 'prompt' => $base,
                    'w' => $size, 'h' => $size, 'out_w' => $img['product_out_size'], 'out_h' => $img['product_out_size'], 'alpha' => false];

                foreach ($p['gallery'] as $gi => $gkey) {
                    $angle = $img['gallery_angles'][$gi % count($img['gallery_angles'])];

                    yield ['group' => 'products', 'key' => $gkey, 'file' => "products/{$gkey}.avif",
                        'prompt' => $img['product_prefix'].$p['archetype']['subject'].', '.$p['look']['prompt'].', '.$angle.$img['product_suffix'],
                        'w' => $size, 'h' => $size, 'out_w' => $img['product_out_size'], 'out_h' => $img['product_out_size'], 'alpha' => false];
                }
            }
        }
    }
}
