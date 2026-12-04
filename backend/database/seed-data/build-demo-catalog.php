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

$heroes = [];
foreach (file($dir.'/category-heroes.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if ($line[0] !== '#') {
        [$slug, $subject] = explode('|', $line, 2);
        $heroes[$slug] = $subject;
    }
}

$categories = [];
foreach ($parents as $p) {
    unset($p['subs']);
    $p['image_prompt'] = $heroes[$p['slug']] ?? throw new RuntimeException('No category hero for '.$p['slug']);
    $categories[] = $p;
}
foreach ($subs as $s) {
    $s['image_prompt'] = $heroes[$s['slug']] ?? throw new RuntimeException('No category hero for '.$s['slug']);
    $categories[] = $s;
}

// ---- Banner parts: our own generated transparent cutouts, composed over procedural backdrops (no AI text, no AI scenes)
$P = [
    // fashion
    'handbag-tan' => 'a structured tan leather handbag with two handles', 'sneakers-white' => 'a pair of white minimal sneakers, side view', 'sunglasses' => 'a pair of tortoiseshell sunglasses, three quarter view',
    'heels-nude' => 'a pair of nude block heel pumps, side view', 'sunhat' => 'a wide brim straw sun hat', 'bag-black' => 'a small black crossbody bag with a gold chain strap',
    'abaya' => 'an elegant black abaya with wide sleeves on an invisible mannequin', 'jacket-olive' => "a men's olive green bomber jacket on an invisible mannequin", 'loafers' => 'a pair of brown leather loafers, side view',
    // tech
    'headphones' => 'a pair of black over-ear wireless headphones', 'earbuds' => 'a pair of small rounded stemless in-ear earbuds next to a small round pebble shaped charging case, plain, no logo', 'smartwatch' => 'a generic round smart watch with a switched-off black round screen and a dark silicone strap, no logo',
    'speaker' => 'a cylindrical portable bluetooth speaker with fabric mesh', 'laptop' => 'a generic thin silver laptop, open, with a switched-off black screen and plain lid', 'keyboard' => 'a mechanical gaming keyboard with colourful backlight and blank keycaps',
    'mouse' => 'a gaming mouse with a colourful light strip', 'camera' => 'a mirrorless camera with a zoom lens, plain body', 'phone' => 'a slim generic smartphone seen from the front with thin uniform bezels, no notch, switched-off plain black screen',
    'smart-lamp' => 'a modern smart desk lamp with an adjustable arm', 'gaming-headset' => 'a black gaming headset with a boom microphone and a purple light ring', 'gamepad' => 'a generic arcade joystick controller with a red ball top and two large round buttons on a black base, no markings',
    'tablet' => 'a generic tablet computer seen from the front with thin bezels and a switched-off plain black screen',
    // home
    'armchair' => 'a modern light grey fabric armchair with wooden legs', 'sofa' => 'a modern three seater sofa in beige fabric', 'floor-lamp' => 'a modern floor lamp with a tall slim stand and a round fabric shade',
    'plant' => 'a leafy green houseplant in a white ceramic pot', 'vase' => 'a modern ceramic vase with a smooth glaze, holding a few dry branches', 'coffee-table' => 'a modern round wooden coffee table with slim legs',
    'pot-set' => 'a stack of three stainless steel cooking pots with glass lids', 'blender' => 'a countertop power blender with a glass jar', 'airfryer' => 'a digital air fryer with a basket, front three quarter view', 'kettle' => 'a modern electric kettle in matte black',
    'cushions' => 'two decorative square cushions in muted colours stacked', 'bedding' => 'a neatly made double bed with white bedding and two pillows', 'rug' => 'a rolled area rug with a geometric pattern',
    // market
    'shopping-bags' => 'three plain coloured paper shopping bags with rope handles', 'gift-red' => 'a gift box wrapped with a red satin ribbon bow', 'gift-gold' => 'a gold gift box with a cream ribbon bow', 'fruit-basket' => 'a wicker basket full of fresh fruit',
    'coffee-bag' => 'a kraft paper coffee bag with coffee beans in front, plain blank', 'olive-oil' => 'a dark glass bottle of olive oil with a cork stopper and plain blank label', 'cart' => 'a shiny metal shopping cart seen from a three quarter angle',
    'skincare' => 'a set of three skincare bottles of different sizes with plain blank labels', 'dates' => 'a wooden bowl full of dates', 'tea-set' => 'a glass teapot with two small tea glasses on a tray',
    // flash / coupon
    'bolt' => 'a glossy 3D yellow lightning bolt shape', 'hourglass' => 'a glossy 3D hourglass with a golden frame and pale sand, no markings', 'ticket' => 'a glossy 3D golden blank ticket coupon shape with no text and no symbols',
    'truck' => 'a stylised glossy 3D toy white delivery van with simple rounded shapes, smooth plain blank front with no grille badge, no emblem, no text, three quarter view', 'parcel' => 'a plain brown cardboard parcel box with tape', 'coins' => 'a stack of shiny golden coins', 'star' => 'a glossy 3D golden five pointed star',
    'gift-open' => 'an open red gift box with a ribbon and golden stars rising out of it', 'bag-sale' => 'a glossy 3D red shopping bag with rope handles and no printing', 'percent' => 'a glossy 3D white percent sign symbol, thick rounded 3D letters',
];
$parts = [];
foreach ($P as $k => $subject) {
    $parts[] = ['key' => $k, 'prompt' => $subject, 'gen' => [1024, 1024], 'max' => 800];
}

// roles: [cx, baseline, max height, max width] as fractions of the banner width / height
$layouts = [
    'hero-desktop' => ['main' => [0.70, 0.88, 0.70, 0.25], 'left' => [0.535, 0.88, 0.46, 0.15], 'right' => [0.875, 0.88, 0.46, 0.13], 'tiny' => [0.62, 0.90, 0.20, 0.08], 'wide' => [0.70, 0.88, 0.58, 0.45]],
    'hero-phone' => ['main' => [0.50, 0.62, 0.50, 0.34], 'left' => [0.27, 0.62, 0.34, 0.20], 'right' => [0.73, 0.62, 0.34, 0.20], 'tiny' => [0.39, 0.64, 0.16, 0.10], 'wide' => [0.50, 0.62, 0.46, 0.60]],
    'side' => ['main' => [0.50, 0.86, 0.70, 0.34], 'left' => [0.28, 0.86, 0.44, 0.20], 'right' => [0.72, 0.86, 0.44, 0.20], 'tiny' => [0.64, 0.88, 0.20, 0.12], 'wide' => [0.50, 0.86, 0.62, 0.62]],
    'promo' => ['main' => [0.50, 0.86, 0.72, 0.22], 'left' => [0.34, 0.86, 0.46, 0.14], 'right' => [0.66, 0.86, 0.46, 0.14], 'tiny' => [0.42, 0.88, 0.20, 0.07], 'wide' => [0.50, 0.86, 0.62, 0.34]],
    'flash' => ['main' => [0.74, 0.88, 0.84, 0.07], 'left' => [0.66, 0.88, 0.70, 0.06], 'right' => [0.82, 0.88, 0.70, 0.06], 'tiny' => [0.58, 0.88, 0.50, 0.05], 'x5' => [0.90, 0.88, 0.60, 0.05], 'x6' => [0.50, 0.88, 0.50, 0.05], 'wide' => [0.74, 0.88, 0.76, 0.14]],
    'flash-phone' => ['main' => [0.72, 0.88, 0.80, 0.11], 'left' => [0.58, 0.88, 0.66, 0.09], 'right' => [0.86, 0.88, 0.66, 0.09], 'tiny' => [0.49, 0.88, 0.46, 0.06], 'x5' => [0.93, 0.88, 0.60, 0.06], 'x6' => [0.40, 0.88, 0.46, 0.06], 'wide' => [0.72, 0.88, 0.76, 0.22]],
    'coupon' => ['main' => [0.50, 0.86, 0.68, 0.36], 'left' => [0.26, 0.86, 0.40, 0.20], 'right' => [0.74, 0.86, 0.44, 0.20], 'tiny' => [0.36, 0.88, 0.20, 0.12], 'wide' => [0.50, 0.86, 0.60, 0.60]],
];

$banners = [];
$palettes = [
    'lifestyle' => [
        ['from' => '#f9ebe4', 'to' => '#e8c3b3', 'glow' => ['#ffffff', 0.74, 0.40, 0.45, 0.55], 'floor' => '#d9ae9c', 'shape' => '#ffffff'],
        ['from' => '#f2e8d8', 'to' => '#d6bf9d', 'glow' => ['#fff7e6', 0.72, 0.38, 0.45, 0.6], 'floor' => '#c4a77f', 'shape' => '#ffffff'],
        ['from' => '#e4ece1', 'to' => '#b3c8ad', 'glow' => ['#ffffff', 0.74, 0.40, 0.45, 0.5], 'floor' => '#9db597', 'shape' => '#ffffff'],
    ],
    'tech' => [
        ['from' => '#071027', 'to' => '#1b3a86', 'glow' => ['#3fa9ff', 0.74, 0.45, 0.42, 0.45], 'floor' => '#0a1838', 'shape' => '#6cc3ff'],
        ['from' => '#0f0622', 'to' => '#43208a', 'glow' => ['#d04bff', 0.74, 0.45, 0.42, 0.45], 'floor' => '#1a0a3a', 'shape' => '#c58bff'],
        ['from' => '#03171d', 'to' => '#0e6a72', 'glow' => ['#38e0cf', 0.74, 0.45, 0.42, 0.4], 'floor' => '#052a30', 'shape' => '#5eead4'],
    ],
    'home' => [
        ['from' => '#f6efe4', 'to' => '#e6d6bd', 'glow' => ['#fffaf0', 0.70, 0.35, 0.5, 0.7], 'floor' => '#b98f62', 'shape' => '#ffffff'],
        ['from' => '#e8edf0', 'to' => '#c4d0d8', 'glow' => ['#ffffff', 0.70, 0.35, 0.5, 0.6], 'floor' => '#a8957f', 'shape' => '#ffffff'],
        ['from' => '#f1d9cb', 'to' => '#d9a98f', 'glow' => ['#ffeadb', 0.70, 0.35, 0.5, 0.6], 'floor' => '#a8765a', 'shape' => '#ffffff'],
    ],
    'market' => [
        ['from' => '#ff8a5c', 'to' => '#ffc27a', 'glow' => ['#fff0d6', 0.74, 0.40, 0.45, 0.6], 'floor' => '#e86a3f', 'shape' => '#ffffff', 'confetti' => ['#ffffff', '#ffe08a', '#ff5d8f', '#2dd4bf']],
        ['from' => '#0fa3a3', 'to' => '#7fe0c9', 'glow' => ['#e6fffa', 0.74, 0.40, 0.45, 0.6], 'floor' => '#0b7f86', 'shape' => '#ffffff', 'confetti' => ['#ffffff', '#ffe08a', '#ff7a59', '#0b5563']],
        ['from' => '#ffb703', 'to' => '#ffe08a', 'glow' => ['#fffbe6', 0.74, 0.40, 0.45, 0.7], 'floor' => '#e09a00', 'shape' => '#ffffff', 'confetti' => ['#ffffff', '#ef476f', '#118ab2', '#06d6a0']],
    ],
];
$sets = [
    'lifestyle' => [['handbag-tan', 'main'], ['sneakers-white', 'left'], ['sunglasses', 'tiny'], ['bag-black', 'right']],
];
$heroSets = [
    'lifestyle' => [
        [['handbag-tan', 'main'], ['sneakers-white', 'left'], ['sunglasses', 'tiny'], ['bag-black', 'right']],
        [['abaya', 'main'], ['heels-nude', 'left'], ['handbag-tan', 'right']],
        [['sunhat', 'main'], ['loafers', 'left'], ['sunglasses', 'tiny'], ['jacket-olive', 'right']],
    ],
    'tech' => [
        [['headphones', 'main'], ['smartwatch', 'left'], ['phone', 'right'], ['earbuds', 'tiny']],
        [['gaming-headset', 'main'], ['keyboard', 'wide2'], ['mouse', 'right'], ['gamepad', 'left']],
        [['speaker', 'main'], ['smart-lamp', 'left'], ['tablet', 'right'], ['camera', 'tiny']],
    ],
    'home' => [
        [['sofa', 'wide'], ['floor-lamp', 'right'], ['plant', 'left']],
        [['airfryer', 'main'], ['blender', 'left'], ['pot-set', 'right'], ['kettle', 'tiny']],
        [['bedding', 'wide'], ['vase', 'right'], ['cushions', 'left']],
    ],
    'market' => [
        [['shopping-bags', 'main'], ['gift-red', 'left'], ['gift-gold', 'right']],
        [['fruit-basket', 'main'], ['coffee-bag', 'left'], ['olive-oil', 'right'], ['dates', 'tiny']],
        [['cart', 'main'], ['skincare', 'left'], ['sneakers-white', 'right'], ['tea-set', 'tiny']],
    ],
];
foreach ($heroSets as $style => $setsOfStyle) {
    foreach ($setsOfStyle as $i => $items) {
        $n = $i + 1;
        $pal = $palettes[$style][$i];
        $items = array_map(fn ($it) => [$it[0], $it[1] === 'wide2' ? 'left' : $it[1]], $items);
        $banners[] = ['key' => "hero-$style-$n-desktop", 'kind' => 'hero', 'device' => 'desktop', 'out' => [1536, 576], 'layout' => 'hero-desktop', 'palette' => $pal, 'style' => $style, 'seed' => $i + 1, 'items' => $items];
        // the phone variant is a real recomposition: fewer pieces, larger, centred on the right two thirds
        $phone = array_slice($items, 0, 3);
        $banners[] = ['key' => "hero-$style-$n-phone", 'kind' => 'hero', 'device' => 'phone', 'out' => [960, 512], 'layout' => 'hero-phone', 'palette' => $pal, 'style' => $style, 'seed' => $i + 11, 'items' => $phone];
    }
}
$sideDefs = [
    ['market', 0, [['phone', 'main'], ['earbuds', 'tiny']]], ['lifestyle', 0, [['sneakers-white', 'main'], ['handbag-tan', 'right']]],
    ['home', 0, [['armchair', 'main'], ['floor-lamp', 'right']]], ['lifestyle', 2, [['skincare', 'main'], ['plant', 'right']]],
    ['tech', 1, [['gaming-headset', 'main'], ['gamepad', 'right']]], ['market', 2, [['fruit-basket', 'main'], ['dates', 'tiny']]],
];
foreach ($sideDefs as $i => [$style, $pi, $items]) {
    if ($i === 0) {
        $style = 'tech';
        $pi = 0;
    }
    $n = $i + 1;
    $banners[] = ['key' => "side-$n-desktop", 'kind' => 'side', 'device' => 'desktop', 'out' => [1152, 640], 'layout' => 'side', 'palette' => $palettes[$style][$pi], 'style' => $style, 'seed' => 30 + $i, 'items' => $items, 'centered' => true];
    $banners[] = ['key' => "side-$n-phone", 'kind' => 'side', 'device' => 'phone', 'out' => [960, 512], 'layout' => 'hero-phone', 'palette' => $palettes[$style][$pi], 'style' => $style, 'seed' => 40 + $i, 'items' => array_slice($items, 0, 2)];
}
$promoDefs = [
    ['market', 0, [['gift-red', 'main'], ['gift-gold', 'left'], ['shopping-bags', 'right']]], ['market', 1, [['cart', 'main'], ['shopping-bags', 'right']]],
    ['lifestyle', 1, [['heels-nude', 'main'], ['handbag-tan', 'left'], ['sunglasses', 'tiny']]], ['tech', 2, [['headphones', 'main'], ['smartwatch', 'left'], ['earbuds', 'tiny']]],
    ['home', 1, [['pot-set', 'main'], ['blender', 'left'], ['kettle', 'tiny']]], ['market', 2, [['coffee-bag', 'main'], ['tea-set', 'left'], ['dates', 'tiny']]],
];
foreach ($promoDefs as $i => [$style, $pi, $items]) {
    $n = $i + 1;
    $banners[] = ['key' => "promo-$n-desktop", 'kind' => 'promo', 'device' => 'desktop', 'out' => [1800, 800], 'layout' => 'promo', 'palette' => $palettes[$style][$pi], 'style' => $style, 'seed' => 50 + $i, 'items' => $items];
    $banners[] = ['key' => "promo-$n-phone", 'kind' => 'promo', 'device' => 'phone', 'out' => [1080, 600], 'layout' => 'hero-phone', 'palette' => $palettes[$style][$pi], 'style' => $style, 'seed' => 60 + $i, 'items' => array_slice($items, 0, 3)];
}
$flashDefs = [
    [['#ffb703', '#fb5607'], [['bolt', 'main'], ['hourglass', 'left'], ['star', 'right'], ['coins', 'x5'], ['bolt', 'tiny']]],
    [['#ef233c', '#ff8fa3'], [['hourglass', 'main'], ['bag-sale', 'left'], ['star', 'right'], ['bolt', 'x5'], ['coins', 'tiny']]],
    [['#7209b7', '#f72585'], [['bolt', 'main'], ['coins', 'left'], ['percent', 'right'], ['star', 'x5'], ['hourglass', 'tiny']]],
    [['#0077b6', '#48cae4'], [['hourglass', 'main'], ['bolt', 'left'], ['percent', 'right'], ['bag-sale', 'x5'], ['star', 'tiny']]],
];
foreach ($flashDefs as $i => [$cols, $items]) {
    $n = $i + 1;
    $pal = ['from' => $cols[0], 'to' => $cols[1], 'glow' => ['#ffffff', 0.80, 0.5, 0.25, 0.5], 'floor' => null, 'shape' => '#ffffff'];
    $banners[] = ['key' => "flash-$n-desktop", 'kind' => 'flash', 'device' => 'desktop', 'out' => [1800, 200], 'layout' => 'flash', 'palette' => $pal, 'style' => 'flash', 'seed' => 70 + $i, 'items' => $items];
    $banners[] = ['key' => "flash-$n-phone", 'kind' => 'flash', 'device' => 'phone', 'out' => [1170, 312], 'layout' => 'flash-phone', 'palette' => $pal, 'style' => 'flash', 'seed' => 80 + $i, 'items' => $items];
}
$couponDefs = [
    'coupon-percent' => [['#5b21b6', '#c026d3'], [['percent', 'main'], ['ticket', 'left'], ['star', 'tiny'], ['coins', 'right']]],
    'coupon-free-shipping' => [['#0369a1', '#38bdf8'], [['truck', 'main'], ['parcel', 'left'], ['star', 'tiny']]],
    'coupon-gift' => [['#be123c', '#fb7185'], [['gift-open', 'main'], ['star', 'tiny'], ['coins', 'right']]],
];
foreach ($couponDefs as $k => [$cols, $items]) {
    $banners[] = ['key' => $k, 'kind' => 'coupon', 'device' => 'desktop', 'out' => [1152, 640], 'layout' => 'coupon', 'palette' => ['from' => $cols[0], 'to' => $cols[1], 'glow' => ['#ffffff', 0.5, 0.45, 0.42, 0.45], 'floor' => null, 'shape' => '#ffffff'], 'style' => 'coupon', 'seed' => 90, 'items' => $items, 'centered' => true];
}

$blueprint = [
    'version' => 1,
    'description' => 'Demo catalog blueprint shared by demo:images:generate and the demo seeders. See docs/plan/decisions.md (demo image pack).',
    'image' => [
        'product_prefix' => 'professional e-commerce product photograph of ',
        'product_suffix' => ', single product centered, entire product fully visible with a wide margin around it, pure white seamless studio background, soft natural shadow underneath, sharp focus, high detail, realistic, soft studio lighting, any screen switched off and plain black, completely unbranded with blank surfaces and no emblem, no symbol, no text, no logo, no letters, no watermark, no people',
        'gallery_angles' => ['seen from a rear three-quarter angle', 'close-up detail view of the materials and texture', 'seen from the side profile'],
        'category_prefix' => 'professional product photograph of ', 'category_suffix' => ', one single object, three quarter front view, centered and filling most of the frame, soft diffused studio lighting from the upper left, on a plain flat solid mid grey background, no floor, no shadow, no reflection, sharp focus, realistic, completely unbranded with blank surfaces, no emblem, no symbol, no text, no letters, no logo, no people',
        'product_gen_size' => 896, 'product_out_size' => 896, 'category_gen_size' => 1024, 'category_out_size' => 512, 'brand_gen_size' => 768, 'brand_out_size' => 512,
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
    'banner_parts' => $parts,
    'banner_layouts' => $layouts,
    'banners' => $banners,
];
file_put_contents($dir.'/demo-catalog.json', json_encode($blueprint, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");
echo count($parents).' parents, '.count($subs).' subs, '.count($archetypes).' archetypes, '.count($brands).' brands, '.count($banners)." banners\n";
