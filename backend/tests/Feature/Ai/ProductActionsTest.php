<?php

use App\Modules\Ai\Enums\AiRunKind;
use App\Modules\Ai\Enums\AiRunOutcome;
use App\Modules\Ai\Jobs\FetchProductPriceData;
use App\Modules\Ai\Models\StoreProductAiRun;
use App\Modules\Ai\Models\StoreProductPriceData;
use App\Modules\Ai\Models\StoreProductSocialPost;
use App\Modules\Ai\Models\TrustedRetailer;
use App\Modules\Billing\Enums\PlanLimit;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Localization\Models\Currency;
use App\Modules\Localization\Services\TenantLanguageService;
use App\Modules\Storefront\Support\ShareLinks;
use App\Shared\Money\Money;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

require_once __DIR__.'/../Catalog/Vendor/VendorCatalogHelpers.php';

/*
| Product actions of the card ⋯ menu (decision #218): menu items + always-on "Create your
| Ad", remote modal bodies (social / price / translate / share), History runs and their
| retention, multi-country price fetch with the tool's own run quota, "Apply to price list"
| through the price list service, vendor Share links (one builder with the storefront).
*/

beforeEach(function (): void {
    Sleep::fake();
    Notification::fake();
    Http::preventStrayRequests();
    config(['ai.providers.openai.api_key' => 'sk-test-key', 'ai.providers.openai.base_url' => 'https://api.openai.com/v1', 'ai.providers.openai.model' => 'gpt-test', 'ai.providers.openai.search_model' => 'gpt-search-test']);
    $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/Ai/price-finder-response.json')), true);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response($fixture),
        'api.openai.com/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => json_encode(['posts' => [
                'x' => ['caption' => 'Silence the noise.', 'hashtags' => ['earbuds']],
                'instagram' => ['caption' => 'Your new favourite earbuds.', 'hashtags' => ['earbuds']],
            ]])]]],
            'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 30],
        ]),
    ]);

    [$this->tenant, $this->owner, $this->sa, $this->ae] = catalogStore('aiact-'.Str::lower(Str::random(6)));
    $this->tenant->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());
    $this->central = Product::factory()->create(['name' => ['en' => 'Wireless Earbuds Pro'], 'summary' => ['en' => 'Forty hours of music.'], 'base_price' => Money::of('24.00')]);
    $this->product = storeProduct($this->tenant, $this->central->id);
    $this->url = fn (string $path) => $this->tenantUrl($this->tenant, 'admin/catalog/products/'.$this->product->id.$path);
    Currency::query()->updateOrCreate(['code' => 'SAR'], ['name' => ['en' => 'Saudi Riyal', 'ar' => 'ريال سعودي'], 'symbol' => 'SAR', 'decimals' => 2, 'rate' => '3.750000', 'is_active' => true, 'is_base' => false, 'rate_synced_at' => now()]);

    foreach (['amazon.sa', 'noon.com', 'jarir.com', 'extra.com'] as $domain) {
        TrustedRetailer::query()->firstOrCreate(['country_id' => $this->sa->id, 'domain' => $domain], ['name' => $domain]);
    }
});

it('lists every action in the card menu and always shows the Create your Ad CTA', function (): void {
    config(['ai.providers.openai.api_key' => null]);
    app()->forgetScopedInstances();

    $this->actingAsVendor($this->owner, $this->tenant)
        ->getJson($this->tenantUrl($this->tenant, 'admin/catalog/products/data?draw=1&start=0&length=12'))
        ->assertOk()
        ->assertSee('data-ai-menu=\"social\"', false)
        ->assertSee('data-ai-menu=\"price\"', false)
        ->assertSee('data-ai-menu=\"translate\"', false)
        ->assertSee('data-ai-menu=\"share\"', false)
        ->assertSee('product-share-modal', false)
        ->assertSee(e(__('catalog::opportunity_card.create_ad')), false);
});

it('renders the four modal bodies for the product', function (string $action, string $marker): void {
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/actions/'.$action))
        ->assertOk()
        ->assertSee($marker, false)
        ->assertSee('data-modal-footer', false);
})->with([
    ['social', 'data-pa-social'],
    ['price', 'data-pa-price'],
    ['translate', 'data-pa-translate'],
    ['share', 'data-pa-share'],
]);

it('builds the share links on the canonical product URL with the vendor_share tags', function (): void {
    $response = $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->url)('/actions/share/links'), ['locale' => 'en', 'tracking' => 1, 'message' => 'Hello'])
        ->assertOk();

    $url = (string) $response->json('data.url');
    expect($url)->toContain('/products/'.$this->product->id.'/')
        ->and($url)->toContain('lang=en&utm_source=vendor_share&utm_medium=share&utm_campaign=product_share')
        ->and(array_keys((array) $response->json('data.targets')))->toBe(ShareLinks::NETWORKS)
        ->and((string) $response->json('data.targets.whatsapp'))->toContain(rawurlencode('Hello '.$url));

    $plain = $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->url)('/actions/share/links'), ['locale' => 'ar', 'tracking' => 0])
        ->assertOk()->json('data.url');
    expect($plain)->toEndWith('?lang=ar');

    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->url)('/actions/share/links'), ['locale' => 'xx'])
        ->assertUnprocessable();
});

it('disables sharing while the product is hidden', function (): void {
    $this->tenant->run(fn () => StoreProduct::query()->whereKey($this->product->id)->update(['is_active' => false]));

    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/actions/share'))
        ->assertOk()
        ->assertSee('data-locked', false)
        ->assertSee(e(__('ai::actions.share.hidden')), false)
        ->assertSee(e(__('ai::actions.share.activate')), false);
});

it('fetches several countries as one History run with one job per country', function (): void {
    Queue::fake();
    $ae = $this->ae;

    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->url)('/ai-price/batch'), ['country_ids' => [$this->sa->id, $ae->id], 'include_image' => 0])
        ->assertStatus(202);

    Queue::assertPushed(FetchProductPriceData::class, 2);
    $this->tenant->run(function (): void {
        $run = StoreProductAiRun::query()->sole();
        expect($run->kind)->toBe(AiRunKind::Price)
            ->and($run->status)->toBe(AiRunOutcome::Running)
            ->and(StoreProductPriceData::query()->where('run_id', $run->id)->count())->toBe(2)
            ->and(StoreProductPriceData::query()->where('use_image', false)->count())->toBe(2);
    });
});

it('settles the run and lists it in History once the job finished', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->url)('/ai-price/batch'), ['country_ids' => [$this->sa->id], 'include_image' => 1])
        ->assertStatus(202);

    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/ai-history/price'))
        ->assertOk()
        ->assertJsonPath('data.runs.0.status', 'ready')
        ->assertJsonPath('data.runs.0.summary.offers', 4);

    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/ai-price/overview'))
        ->assertOk()
        ->assertJsonPath('data.summary.countries', 1)
        ->assertJsonPath('data.summary.offers', 4);
});

it('refuses a fetch that needs more runs than the plan has left this month', function (): void {
    $plan = Plan::factory()->create(['limits' => [PlanLimit::AiPriceRuns->value => 0]]);
    Subscription::factory()->create(['tenant_id' => $this->tenant->id, 'plan_id' => $plan->id]);

    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->url)('/ai-price/batch'), ['country_ids' => [$this->sa->id]])
        ->assertStatus(429);
    Http::assertNothingSent();
});

it('applies the suggested price through the price list as a fixed profit per country', function (): void {
    $this->tenant->run(fn () => StoreProductPriceData::query()->create([
        'store_product_id' => $this->product->id, 'country_id' => $this->sa->id, 'status' => 'ready', 'sample_size' => 3,
        'min_minor' => 3000, 'median_minor' => 5000, 'max_minor' => 7000, 'suggested_minor' => 5000, 'fetched_at' => now(),
    ]));

    $plan = $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/ai-price/plan'), [])->assertOk();
    expect($plan->json('data.rows.0.country_id'))->toBe($this->sa->id)
        ->and($plan->json('data.rows.0.new_customer'))->toBe('$50.00');

    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/ai-price/apply'), [])->assertOk()->assertJsonPath('data.count', 1);

    $this->tenant->run(function (): void {
        $markup = StoreProduct::query()->find($this->product->id)->markup;
        expect($markup[(string) $this->sa->id]['profit_type'])->toBe('fixed');
    });
});

it('deletes a social run from History', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->url)('/ai-social'), ['platforms' => ['x', 'instagram'], 'locales' => ['en'], 'tone' => 'luxury', 'hashtags' => 0])
        ->assertStatus(202);

    $runs = $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/ai-history/social'))->assertOk()->json('data.runs');
    expect($runs)->toHaveCount(1)->and($runs[0]['settings']['tone'])->toBe('luxury')->and($runs[0]['status'])->toBe('ready');

    $this->tenant->run(fn () => expect(StoreProductSocialPost::query()->whereNotNull('run_id')->count())->toBe(2)
        ->and(StoreProductSocialPost::query()->first()->hashtags)->toBe([]));

    $this->actingAsVendor($this->owner, $this->tenant)->deleteJson(($this->url)('/ai-history/social/'.$runs[0]['id']))->assertOk()->assertJsonCount(0, 'data.runs');
});

it('prunes runs older than the plan history days', function (): void {
    $plan = Plan::factory()->create(['limits' => [PlanLimit::AiSocialHistoryDays->value => 90]]);
    Subscription::factory()->create(['tenant_id' => $this->tenant->id, 'plan_id' => $plan->id]);
    $this->tenant->run(function (): void {
        $old = StoreProductAiRun::query()->create(['store_product_id' => $this->product->id, 'kind' => 'social', 'status' => 'ready']);
        $old->forceFill(['created_at' => now()->subDays(91)])->save();
        StoreProductAiRun::query()->create(['store_product_id' => $this->product->id, 'kind' => 'social', 'status' => 'ready']);
    });

    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/ai-history/social'))->assertOk()->assertJsonCount(1, 'data.runs');
});

it('keeps the actions away from staff without the manage permission', function (): void {
    $viewer = catalogStaff($this->tenant, ['catalog.products.view']);

    $this->actingAsVendor($viewer, $this->tenant)->get(($this->url)('/actions/social'))->assertForbidden();
    $this->actingAsVendor($viewer, $this->tenant)->postJson(($this->url)('/ai-price/apply'), [])->assertForbidden();
    $this->actingAsVendor($viewer, $this->tenant)->get(($this->url)('/actions/share'))->assertOk();
});
