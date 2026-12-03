<?php

/**
 * Builds demo-catalog.json from demo-catalog.source.txt.
 * Usage: php backend/database/seed-data/build-demo-catalog.php
 */
$dir = __DIR__;
$groups = [];
$brands = [];
$models = [];
$looks = [];
$parents = [];
$subs = [];
$archetypes = [];
$curParent = null;
$curSub = null;
$sort = 0;
$tiers = [0.85, 0.95, 1.0, 1.1, 1.25];
$shapes = ['hexagon', 'circle with a leaf', 'overlapping triangles', 'crescent', 'diamond', 'spiral', 'shield', 'wave', 'star', 'arch'];
$colors = ['deep teal', 'royal blue', 'warm orange', 'emerald green', 'crimson red', 'purple', 'gold', 'charcoal', 'turquoise', 'magenta', 'navy', 'forest green'];
$brandCount = 0;

foreach (file($dir.'/demo-catalog.source.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if ($line[0] === '#') {
        continue;
    }
    $f = explode('|', $line);
    $t = array_shift($f);

    switch ($t) {
        case 'G':
            $groups[$f[0]] = ['style' => $f[1]];
            break;
        case 'B':
            $n = count(array_filter($brands, fn ($b) => $b['group'] === $f[0]));
            $brands[] = [
                'slug' => $f[1], 'en' => $f[2], 'ar' => $f[3], 'group' => $f[0], 'tier' => $tiers[$n],
                'logo_prompt' => 'minimalist flat vector logo emblem, an abstract '.$shapes[$brandCount % 10].' symbol in '.$colors[$brandCount % 12].', centered on a plain flat white background, simple geometric shapes, no text, no letters, no words',
            ];
            $brandCount++;
            break;
        case 'M':
            $models[$f[0]][] = ['key' => $f[1], 'en' => $f[2], 'ar' => $f[3], 'mult' => (float) $f[4]];
            break;
        case 'L':
            $looks[$f[0]][] = ['key' => $f[1], 'en' => $f[2], 'ar' => $f[3], 'prompt' => $f[4]];
            break;
        case 'P':
            $curParent = $f[0];
            $parents[$f[0]] = ['slug' => $f[0], 'parent' => null, 'en' => $f[1], 'ar' => $f[2], 'brand_group' => $f[3], 'style' => $f[4], 'sort' => ++$sort, 'subs' => []];
            break;
        case 'S':
            $curSub = $f[0];
            $subs[$f[0]] = ['slug' => $f[0], 'parent' => $curParent, 'en' => $f[1], 'ar' => $f[2], 'brand_group' => $parents[$curParent]['brand_group'], 'style' => $parents[$curParent]['style'], 'sort' => ++$sort];
            $parents[$curParent]['subs'][] = $f[0];
            break;
        case 'A':
            [$min, $max] = array_map('floatval', explode('-', $f[4]));
            $archetypes[] = ['key' => $f[0], 'category' => $curSub, 'en' => $f[1], 'ar' => $f[2], 'subject' => $f[3], 'price_min' => $min, 'price_max' => $max, 'models' => $f[5], 'looks' => $f[6], 'brand_group' => $parents[$curParent]['brand_group'], 'style' => $parents[$curParent]['style']];
            break;
    }
}

$firstSubject = function (string $sub) use ($archetypes) {
    foreach ($archetypes as $a) {
        if ($a['category'] === $sub) {
            return $a['subject'];
        }
    }
};
$strip = fn (string $s) => preg_replace('/, (no (text|logo|lettering|printed words|numbers or text|label text)[^,]*|plain[^,]*|slightly angled|seen[^,]*)$/', '', $s);

$categories = [];
foreach ($parents as $p) {
    $three = array_map(fn ($s) => $strip($firstSubject($s)), array_slice($p['subs'], 0, 3));
    $p['image_prompt'] = 'isolated cutout illustration of a neat arrangement of '.implode('; ', $three).' grouped together, ';
    unset($p['subs']);
    $categories[] = $p;
}
foreach ($subs as $s) {
    $s['image_prompt'] = 'isolated cutout product illustration of '.$strip($firstSubject($s['slug'])).', ';
    $categories[] = $s;
}

$h = fn (string $scene, string $extra = '') => $scene.', premium e-commerce promotional banner artwork, professional studio lighting, rich colours, generous empty space for a headline, no text, no letters, no words, no logos, no people'.$extra;
$banners = [];
$heroes = [
    'lifestyle' => ['a stylish fashion flat lay of clothes, shoes, a handbag and sunglasses on a warm beige backdrop', 'an elegant abaya and modern outfits displayed on invisible mannequins in a bright minimal boutique', 'colourful summer fashion accessories floating around, pastel gradient background'],
    'tech' => ['sleek smartphones, headphones and a laptop floating with glowing blue light on a dark gradient background', 'a futuristic gaming setup with a console, controller and neon lights', 'smart home devices, a smart speaker and lamp in a modern bright living room'],
    'home' => ['a bright modern living room with a sofa, plants and warm sunlight', 'a stylish kitchen with cookware, appliances and fresh ingredients on a wooden counter', 'a cozy bedroom with soft bedding, lamp and decor in calm pastel tones'],
    'market' => ['a vibrant market scene of colourful shopping bags, gift boxes and balloons bursting with confetti', 'a fresh grocery spread of fruit, vegetables, coffee and pastries on a wooden table', 'a mix of everyday products, electronics, fashion and home goods arranged in a colourful collage'],
];
foreach ($heroes as $style => $scenes) {
    foreach ($scenes as $i => $scene) {
        $n = $i + 1;
        $banners[] = ['key' => "hero-$style-$n-desktop", 'kind' => 'hero', 'device' => 'desktop', 'gen' => [1536, 576], 'out' => [1536, 576], 'prompt' => $h($scene, ', wide panoramic composition with the subject on the right side')];
        $banners[] = ['key' => "hero-$style-$n-phone", 'kind' => 'hero', 'device' => 'phone', 'gen' => [960, 512], 'out' => [960, 512], 'prompt' => $h($scene, ', centered composition')];
    }
}
$side = ['a modern smartphone and earbuds on a bold blue background', 'a pair of sneakers and a handbag on a coral pink background', 'a stylish armchair and lamp on a warm yellow background', 'a skincare bottle set on a soft green background with leaves', 'a gaming controller and headset on a dark purple background', 'a basket of fresh fruit on a light orange background'];
foreach ($side as $i => $s) {
    $banners[] = ['key' => 'side-'.($i + 1), 'kind' => 'side', 'device' => 'desktop', 'gen' => [1152, 640], 'out' => [1152, 640], 'prompt' => $h($s)];
}
$promo = ['a pile of wrapped gifts with ribbons on a rose gold background', 'a shopping cart filled with colourful goods on a teal background', 'sale tags and balloons in red and white, festive confetti', 'a pair of headphones and a watch on a golden background', 'summer outdoor gear, a tent and a bicycle on a sky blue background', 'kitchen appliances and cookware on a cream background'];
foreach ($promo as $i => $s) {
    $banners[] = ['key' => 'promo-'.($i + 1), 'kind' => 'promo', 'device' => 'desktop', 'gen' => [1152, 512], 'out' => [1152, 512], 'prompt' => $h($s)];
}
$flash = ['lightning bolts and clocks in electric yellow and orange abstract shapes', 'a countdown themed abstract design with hourglass and sparkles in red', 'bold abstract speed lines and stars in magenta and gold', 'abstract flame and lightning shapes in orange and deep blue'];
foreach ($flash as $i => $s) {
    $banners[] = ['key' => 'flash-'.($i + 1), 'kind' => 'flash', 'device' => 'desktop', 'gen' => [1728, 320], 'out' => [1728, 192], 'prompt' => $h($s, ', ultra wide horizontal band, abstract decorative composition')];
}
$coupon = ['coupon-percent' => 'a floating golden ticket coupon shape with a large percent symbol shape and sparkles on a purple background', 'coupon-free-shipping' => 'a delivery truck and a parcel box with speed lines on a bright blue background', 'coupon-gift' => 'an open gift box with ribbon and stars bursting out on a warm red background'];
foreach ($coupon as $k => $s) {
    $banners[] = ['key' => $k, 'kind' => 'coupon', 'device' => 'desktop', 'gen' => [1152, 640], 'out' => [1152, 640], 'prompt' => $h($s)];
}

$blueprint = [
    'version' => 1,
    'description' => 'Demo catalog blueprint shared by demo:images:generate and the demo seeders. See docs/plan/decisions.md (demo image pack).',
    'image' => [
        'product_prefix' => 'professional e-commerce product photograph of ',
        'product_suffix' => ', single product centered, entire product fully visible with a wide margin around it, pure white seamless studio background, soft natural shadow underneath, sharp focus, high detail, realistic, soft studio lighting, completely unbranded with blank surfaces and no emblem, no symbol, no text, no logo, no letters, no watermark, no people',
        'gallery_angles' => ['seen from a rear three-quarter angle', 'close-up detail view of the materials and texture', 'seen from the side profile'],
        'category_suffix' => 'plain flat pure white background, centered, soft even lighting, no shadow, sharp clean edges, completely unbranded with blank surfaces and no emblem, no symbol, no text, no logo, no people',
        'product_gen_size' => 896, 'product_out_size' => 896, 'category_gen_size' => 768, 'category_out_size' => 512, 'brand_gen_size' => 768, 'brand_out_size' => 512,
        'gallery_ratio' => 0.2, 'gallery_extra_max' => 2,
    ],
    'expansion' => [
        'brands_per_archetype' => 2,
        'grouped' => [
            'note' => 'Seeder products (DemoCatalog::groupedProducts()): product = archetype x brand (every brand of the archetype brand group) x series; ALL looks x models of the archetype are variants of that one product. Image keys stay archetype-look.',
            'series' => [
                ['key' => 'classic', 'en' => 'Classic', 'ar' => 'كلاسيك', 'mult' => 1],
                ['key' => 'lite', 'en' => 'Lite', 'ar' => 'لايت', 'mult' => 0.82],
                ['key' => 'pro', 'en' => 'Pro', 'ar' => 'برو', 'mult' => 1.18],
                ['key' => 'max', 'en' => 'Max', 'ar' => 'ماكس', 'mult' => 1.38],
                ['key' => 'elite', 'en' => 'Elite', 'ar' => 'إليت', 'mult' => 1.6],
            ],
        ],
        'note' => 'product = archetype x brand (2 of the 5 in the archetype brand group, offset crc32(key) % 5 and +2) x look x model. Implemented by App\\Modules\\Catalog\\Support\\DemoCatalog\\DemoCatalog::products().',
    ],
    'brand_groups' => $groups,
    'brands' => $brands,
    'model_sets' => $models,
    'look_sets' => $looks,
    'categories' => $categories,
    'archetypes' => $archetypes,
    'banners' => $banners,
];
file_put_contents($dir.'/demo-catalog.json', json_encode($blueprint, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");
echo count($parents).' parents, '.count($subs).' subs, '.count($archetypes).' archetypes, '.count($brands).' brands, '.count($banners)." banners\n";
