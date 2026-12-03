<?php

namespace App\Shared\Seeding\Demo;

/**
 * Bilingual (ar / en) copy for demo products, categories and reviews. Deterministic:
 * every pick is a pure function of a hash, so the same product always gets the same text.
 */
final class DemoText
{
    /**
     * Brand group => [[en, ar] x 5 selling points].
     *
     * @var array<string, list<array{0: string, 1: string}>>
     */
    private const POINTS = [
        'tech' => [['Fast and responsive in everyday use', 'سريع وسلس في الاستخدام اليومي'], ['Long-lasting battery for a full day', 'بطارية تدوم يوماً كاملاً'], ['Premium build with a clean modern design', 'تصنيع فاخر بتصميم عصري أنيق'], ['Easy setup and wide compatibility', 'إعداد سهل وتوافق واسع'], ['Backed by a one-year warranty', 'مشمول بضمان لمدة عام']],
        'gaming' => [['Low latency for competitive play', 'استجابة سريعة للعب التنافسي'], ['Comfortable grip for long sessions', 'قبضة مريحة لجلسات اللعب الطويلة'], ['Vivid performance with smooth frame rates', 'أداء حيوي ومعدل إطارات سلس'], ['Durable materials built for daily use', 'خامات متينة مصممة للاستخدام اليومي'], ['Plug and play with major platforms', 'جاهز للتشغيل مع أشهر المنصات']],
        'appliance' => [['Energy-efficient operation', 'تشغيل موفر للطاقة'], ['Quiet motor that will not disturb the house', 'محرك هادئ لا يزعج أهل البيت'], ['Simple controls and easy to clean', 'أزرار بسيطة وسهل التنظيف'], ['Safety protection built in', 'حماية أمان مدمجة'], ['Two-year service warranty', 'ضمان صيانة لمدة عامين']],
        'fashion' => [['Soft breathable fabric that feels great all day', 'قماش ناعم ومريح يدوم طوال اليوم'], ['Modern cut that suits every occasion', 'قصّة عصرية تناسب كل المناسبات'], ['Holds its shape and colour after washing', 'يحافظ على شكله ولونه بعد الغسيل'], ['Carefully stitched for lasting wear', 'خياطة متقنة لمتانة تدوم'], ['Easy to mix and match with your wardrobe', 'سهل التنسيق مع ملابسك']],
        'family' => [['Safe, child-friendly materials', 'خامات آمنة وصديقة للأطفال'], ['Bright design kids love', 'تصميم مبهج يحبه الأطفال'], ['Easy for parents to clean and carry', 'سهل التنظيف والحمل للوالدين'], ['Encourages creativity and play', 'ينمّي الإبداع واللعب'], ['Tested for durability', 'خضع لاختبارات المتانة']],
        'beauty' => [['Gentle formula suitable for daily use', 'تركيبة لطيفة مناسبة للاستخدام اليومي'], ['Dermatologically tested', 'مختبر جلدياً'], ['Long-lasting finish all day', 'ثبات يدوم طوال اليوم'], ['Beautiful packaging, great as a gift', 'عبوة أنيقة تصلح كهدية'], ['Cruelty-free and carefully sourced', 'خالٍ من القسوة على الحيوان ومصدره موثوق']],
        'furniture' => [['Sturdy construction that lasts for years', 'هيكل متين يدوم لسنوات'], ['Clean lines that fit any room', 'خطوط نظيفة تناسب أي غرفة'], ['Simple assembly with all fittings included', 'تركيب سهل مع كامل الملحقات'], ['Easy-care finish resists daily wear', 'تشطيب سهل العناية يقاوم الاستخدام اليومي'], ['Comfort designed around real homes', 'راحة مصممة للمنازل الحقيقية']],
        'kitchen' => [['Food-safe materials throughout', 'خامات آمنة للطعام بالكامل'], ['Practical design that saves space', 'تصميم عملي يوفر المساحة'], ['Dishwasher friendly where stated', 'مناسب لغسالة الأطباق عند الإشارة'], ['Built to handle daily cooking and serving', 'مصنوع لتحمل الطبخ والتقديم اليومي'], ['Weather-resistant for outdoor use', 'مقاوم للعوامل الجوية للاستخدام الخارجي']],
        'sport' => [['Lightweight and built for movement', 'خفيف الوزن ومصمم للحركة'], ['Reinforced for intense training', 'معزّز للتمارين المكثفة'], ['Non-slip surfaces for confident control', 'أسطح مانعة للانزلاق لتحكم واثق'], ['Easy to store and transport', 'سهل التخزين والنقل'], ['Trusted by regular athletes', 'يثق به الرياضيون المنتظمون']],
        'food' => [['Fresh quality you can taste', 'جودة طازجة تتذوقها'], ['Carefully packed to keep its freshness', 'معبأ بعناية للحفاظ على النضارة'], ['Great value for the whole family', 'قيمة ممتازة لكل العائلة'], ['No artificial colours added', 'بدون ألوان صناعية مضافة'], ['Check the pack for the best before date', 'راجع العبوة لمعرفة تاريخ الصلاحية']],
        'stationery' => [['Smooth, reliable performance', 'أداء سلس وموثوق'], ['Made for school, office and hobbies', 'مصمم للمدرسة والمكتب والهوايات'], ['Quality materials that last', 'خامات عالية الجودة تدوم'], ['Neat, practical design', 'تصميم أنيق وعملي'], ['A great gift for creative minds', 'هدية رائعة للمبدعين']],
        'luxury' => [['Refined finish with attention to detail', 'تشطيب راقٍ واهتمام بالتفاصيل'], ['Presented in elegant packaging', 'يُقدّم في عبوة أنيقة'], ['Timeless style that never feels dated', 'أناقة خالدة لا تبلى'], ['Crafted from quality materials', 'مصنوع من خامات عالية الجودة'], ['A memorable gift for special moments', 'هدية لا تُنسى للّحظات الخاصة']],
    ];

    /**
     * Rating => [[en title, en comment, ar title, ar comment] x 4].
     *
     * @var array<int, list<array{0: string, 1: string, 2: string, 3: string}>>
     */
    private const REVIEWS = [
        5 => [
            ['Excellent quality', 'Exactly as described and arrived quickly. Very happy with this purchase.', 'جودة ممتازة', 'مطابق للوصف ووصل بسرعة. سعيد جداً بهذا الشراء.'],
            ['Highly recommended', 'Better than I expected for the price. I would buy again.', 'أنصح به بشدة', 'أفضل مما توقعت بهذا السعر. سأشتريه مرة أخرى.'],
            ['Perfect', 'Great finish and works perfectly. Packaging was careful too.', 'ممتاز', 'تشطيب رائع ويعمل بشكل مثالي. والتغليف كان متقناً.'],
            ['Love it', 'My whole family likes it. Fast delivery and good service.', 'أعجبني كثيراً', 'أعجب كل أفراد العائلة. توصيل سريع وخدمة جيدة.'],
        ],
        4 => [
            ['Very good', 'Good quality overall. Small details could be better but I am satisfied.', 'جيد جداً', 'جودة جيدة بشكل عام. بعض التفاصيل قابلة للتحسين لكني راضٍ.'],
            ['Worth the price', 'Does what it should for a fair price. Delivery was on time.', 'يستحق السعر', 'يؤدي المطلوب بسعر عادل. وصل في الموعد.'],
            ['Nice product', 'Looks good and feels solid. Would recommend to friends.', 'منتج جميل', 'شكله جيد ومتين. سأنصح به أصدقائي.'],
            ['Happy with it', 'Matches the photos. One star off only because the manual is short.', 'راضٍ عنه', 'مطابق للصور. نجمة أقل فقط لأن دليل الاستخدام مختصر.'],
        ],
        3 => [
            ['It is okay', 'Average quality for the price. Works but nothing special.', 'مقبول', 'جودة متوسطة بالنسبة للسعر. يعمل لكنه ليس مميزاً.'],
            ['Decent', 'Fine for basic use. I expected slightly better materials.', 'لا بأس به', 'مناسب للاستخدام الأساسي. توقعت خامات أفضل قليلاً.'],
        ],
        2 => [
            ['Not great', 'Took longer to arrive and the finish was not as nice as the photos.', 'ليس رائعاً', 'تأخر وصوله والتشطيب لم يكن بجمال الصور.'],
        ],
    ];

    public static function pick(int $hash, int $count): int
    {
        return abs($hash) % max(1, $count);
    }

    /**
     * @return array{description: array<string, string>, summary: array<string, string>, keywords: array<string, string>}
     */
    public static function product(string $group, string $brandEn, string $brandAr, string $nameEn, string $nameAr, string $archEn, string $archAr, string $categoryEn, string $categoryAr, int $hash): array
    {
        $points = self::POINTS[$group] ?? self::POINTS['tech'];
        $start = self::pick($hash, count($points));
        $chosen = [$points[$start], $points[($start + 1) % count($points)], $points[($start + 2) % count($points)]];

        $listEn = implode('', array_map(static fn (array $point): string => '<li>'.e($point[0]).'</li>', $chosen));
        $listAr = implode('', array_map(static fn (array $point): string => '<li>'.e($point[1]).'</li>', $chosen));
        $summaryEn = "{$nameEn}: {$chosen[0][0]}.";
        $summaryAr = "{$nameAr}: {$chosen[0][1]}.";

        return [
            'description' => [
                'en' => '<p>'.e("Meet the {$nameEn} from {$brandEn}, a dependable pick in our {$categoryEn} range.").'</p><ul>'.$listEn.'</ul><p>'.e('Ships from our warehouse with careful packaging and order tracking.').'</p>',
                'ar' => '<p>'.e("تعرّف على {$nameAr} من {$brandAr}، خيار موثوق ضمن قسم {$categoryAr}.").'</p><ul>'.$listAr.'</ul><p>'.e('يُشحن من مستودعنا بتغليف متقن مع إمكانية تتبع الطلب.').'</p>',
            ],
            'summary' => ['en' => $summaryEn, 'ar' => $summaryAr],
            'keywords' => ['en' => strtolower("{$brandEn}, {$archEn}, {$categoryEn}"), 'ar' => "{$brandAr}، {$archAr}، {$categoryAr}"],
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function category(string $nameEn, string $nameAr, bool $parent): array
    {
        return $parent
            ? ["Shop {$nameEn}: a wide selection from trusted brands at everyday prices.", "تسوّق {$nameAr}: تشكيلة واسعة من علامات موثوقة بأسعار مناسبة."]
            : ["Browse {$nameEn} with fast delivery and easy returns.", "تصفّح {$nameAr} مع توصيل سريع وإرجاع سهل."];
    }

    /**
     * @return array{title: array<string, string>, comment: array<string, string>, locale: string}
     */
    public static function review(int $rating, int $hash): array
    {
        $pool = self::REVIEWS[$rating] ?? self::REVIEWS[4];
        $row = $pool[self::pick($hash, count($pool))];
        $locale = $hash % 5 < 2 ? 'ar' : 'en';

        return ['title' => ['en' => $row[0], 'ar' => $row[2]], 'comment' => ['en' => $row[1], 'ar' => $row[3]], 'locale' => $locale];
    }
}
