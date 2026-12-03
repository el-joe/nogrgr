<?php

use App\Modules\Ai\Enums\AiFeature;
use App\Modules\Ai\Enums\AiRunStatus;
use App\Modules\Ai\Jobs\FetchProductPriceData;
use App\Modules\Ai\Jobs\GenerateProductSocialPosts;
use App\Modules\Ai\Models\AiUsageLog;
use App\Modules\Ai\Models\StoreProductPriceData;
use App\Modules\Ai\Models\StoreProductSocialPost;
use App\Modules\Ai\Models\TrustedRetailer;
use App\Modules\Ai\Services\SocialPosts\SocialPostService;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Models\Currency;
use App\Modules\Localization\Services\TenantLanguageService;
use App\Shared\Money\Money;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

require_once __DIR__.'/../Catalog/Vendor/VendorCatalogHelpers.php';

/*
| "Fetch AI price data" + "Generate social media posts" of a product (decision #187,
| Http::fake, sync queue): queued runs saved in the tenant DB, PHP validation of the
| listings, monthly `ai_calls` quota (one usage row per run), disabled-with-reason while the
| provider is unavailable, permissions, tenant isolation.
*/

beforeEach(function (): void {
    Sleep::fake();
    Notification::fake();
    Http::preventStrayRequests();
    config(['ai.providers.openai.api_key' => 'sk-test-key', 'ai.providers.openai.base_url' => 'https://api.openai.com/v1', 'ai.providers.openai.model' => 'gpt-test', 'ai.providers.openai.search_model' => 'gpt-search-test']);
    $this->down = false;
    $down = fn () => $this->down ? Http::response(['error' => ['message' => 'bad key', 'code' => 'invalid_api_key']], 401) : null;
    $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/Ai/price-finder-response.json')), true);
    Http::fake([
        'api.openai.com/v1/responses' => fn () => $down() ?? Http::response($fixture),
        'api.openai.com/v1/chat/completions' => fn () => $down() ?? Http::response([
            'choices' => [['message' => ['content' => json_encode(['posts' => [
                'x' => ['caption' => 'Silence the noise, keep the music.', 'hashtags' => ['earbuds', '#music', 'earbuds']],
                'instagram' => ['caption' => 'Your new favourite earbuds.', 'hashtags' => ['earbuds']],
            ]])]]],
            'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 30],
        ]),
    ]);

    [$this->tenant, $this->owner, $this->sa] = catalogStore('aitools-'.Str::lower(Str::random(6)));
    $this->tenant->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());
    $this->central = Product::factory()->create(['name' => ['en' => 'Wireless Earbuds Pro'], 'base_price' => Money::of('24.00')]);
    $this->product = storeProduct($this->tenant, $this->central->id);
    $this->url = fn (string $path) => $this->tenantUrl($this->tenant, 'admin/catalog/products/'.$this->product->id.$path);

    // Platform rate used to convert the listings: 3.75 SAR per USD, synced.
    Currency::query()->updateOrCreate(['code' => 'SAR'], ['name' => ['en' => 'Saudi Riyal', 'ar' => 'ريال سعودي'], 'symbol' => 'SAR', 'decimals' => 2, 'rate' => '3.750000', 'is_active' => true, 'is_base' => false, 'rate_synced_at' => now()]);

    foreach (['amazon.sa', 'noon.com', 'jarir.com', 'extra.com'] as $domain) {
        TrustedRetailer::query()->firstOrCreate(['country_id' => $this->sa->id, 'domain' => $domain], ['name' => $domain]);
    }
});

it('fetches, validates and saves price data for a selling country as a suggestion only', function (): void {
    $vendor = $this->actingAsVendor($this->owner, $this->tenant);

    $vendor->getJson(($this->url)('/ai-price?country_id='.$this->sa->id))->assertOk()->assertJsonPath('data.price.status', null)->assertJsonPath('data.price.has_result', false);

    $vendor->postJson(($this->url)('/ai-price'), ['country_id' => $this->sa->id])->assertStatus(202);

    // Sync queue: the job already ran. Saved per store product + country, in USD minor units.
    $vendor->getJson(($this->url)('/ai-price?country_id='.$this->sa->id))
        ->assertOk()
        ->assertJsonPath('data.price.status', 'ready')
        ->assertJsonPath('data.price.result.sample_size', 4)
        ->assertJsonPath('data.price.result.min', '$399.73')
        ->assertJsonPath('data.price.result.median', '$419.74')
        ->assertJsonPath('data.price.result.max', '$433.33')
        ->assertJsonPath('data.price.result.sources.0.url', 'https://www.amazon.sa/dp/B0FIXTURE01')
        ->assertJsonPath('data.price.result.sources.0.original', '1,499.00 SAR');

    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/responses')
        && $request['model'] === 'gpt-search-test'
        && $request['tools'][0]['type'] === 'web_search'
        && $request['tools'][0]['user_location']['country'] === 'SA'
        && $request['tools'][0]['filters']['allowed_domains'] === ['amazon.sa', 'noon.com', 'jarir.com', 'extra.com']
        && $request['text']['format']['type'] === 'json_schema'
        && $request['text']['format']['strict'] === true
        && str_contains($request['input'], 'Wireless Earbuds Pro'));

    $this->tenant->run(function (): void {
        $row = StoreProductPriceData::query()->sole();
        expect($row->status)->toBe(AiRunStatus::Ready)
            ->and($row->min_minor)->toBe(39973)->and($row->median_minor)->toBe(41974)->and($row->max_minor)->toBe(43333)
            ->and($row->rejected)->toMatchArray(['used' => 1, 'no_match' => 1, 'low_confidence' => 1, 'untrusted' => 1, 'duplicate' => 1, 'invalid' => 1])
            ->and($row->fetched_at)->not->toBeNull();
        // Nothing applied to the store product.
        expect(StoreProduct::query()->find($this->product->id)->markup)->toBe($this->product->markup);
    });

    $log = AiUsageLog::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->sole();
    expect($log->feature)->toBe(AiFeature::PriceFinder)->and($log->prompt_tokens)->toBe(4210)->and($log->model)->toBe('gpt-search-test');
});

it('queues the fetch instead of blocking the request', function (): void {
    Queue::fake();

    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/ai-price'), ['country_id' => $this->sa->id])
        ->assertStatus(202)
        ->assertJsonPath('data.price.status', 'queued')
        ->assertJsonPath('data.price.active', true);

    Queue::assertPushed(FetchProductPriceData::class, 1);
    Http::assertNothingSent();

    // A second click while it waits does not queue or count again.
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/ai-price'), ['country_id' => $this->sa->id])->assertStatus(202);
    Queue::assertPushed(FetchProductPriceData::class, 1);
});

it('only searches the store selling countries', function (): void {
    $gb = Country::query()->where('iso2', 'GB')->first() ?? Country::factory()->iso('GB')->create();

    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->url)('/ai-price'), ['country_id' => $gb->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['country_id']);
    Http::assertNothingSent();
});

it('keeps the failure and no usage row when the provider is down', function (): void {
    $this->down = true;
    $vendor = $this->actingAsVendor($this->owner, $this->tenant);

    $vendor->postJson(($this->url)('/ai-price'), ['country_id' => $this->sa->id])->assertStatus(202);
    $vendor->getJson(($this->url)('/ai-price?country_id='.$this->sa->id))->assertOk()->assertJsonPath('data.price.status', 'failed')->assertJsonPath('data.price.has_result', false);

    expect(AiUsageLog::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count())->toBe(0);
});

it('writes, saves and lets the vendor edit social posts per platform and language', function (): void {
    $vendor = $this->actingAsVendor($this->owner, $this->tenant);

    $vendor->postJson(($this->url)('/ai-social'), ['platforms' => ['x', 'instagram'], 'locales' => ['en']])->assertStatus(202);

    $posts = $vendor->getJson(($this->url)('/ai-social'))->assertOk()->assertJsonPath('data.social.active', false)->json('data.social.posts');
    $x = collect($posts)->firstWhere('platform', 'x');

    expect($posts)->toHaveCount(2)
        ->and($x['status'])->toBe('ready')
        ->and($x['text'])->toContain('Silence the noise')->toContain('/products/'.$this->product->id)->toContain('#earbuds #music')
        ->and(mb_strlen($x['text']))->toBeLessThanOrEqual(280);

    // One request = one text call for the language = one usage row.
    Http::assertSentCount(1);
    expect(AiUsageLog::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->sole()->feature)->toBe(AiFeature::SocialPost);

    $vendor->putJson($x['update_url'], ['text' => 'My own words'])->assertOk();
    $this->tenant->run(fn () => expect(StoreProductSocialPost::query()->find($x['id'])->text)->toBe('My own words'));

    $vendor->deleteJson($x['delete_url'])->assertOk()->assertJsonCount(1, 'data.social.posts');

    $vendor->postJson(($this->url)('/ai-social'), ['platforms' => ['myspace'], 'locales' => ['en']])->assertUnprocessable();
    $vendor->postJson(($this->url)('/ai-social'), ['platforms' => ['x'], 'locales' => ['de']])->assertUnprocessable();
});

it('queues the social posts job', function (): void {
    Queue::fake();

    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/ai-social'), ['platforms' => ['x'], 'locales' => ['en', 'ar']])
        ->assertStatus(202)->assertJsonPath('data.social.active', true)->assertJsonCount(2, 'data.social.posts');

    Queue::assertPushed(GenerateProductSocialPosts::class, 1);
});

it('shares the monthly ai_calls quota between the tools and shows the limit reached state', function (): void {
    $plan = Plan::factory()->create(['limits' => ['ai_calls' => 2]]);
    Subscription::factory()->create(['tenant_id' => $this->tenant->id, 'plan_id' => $plan->id]);
    $vendor = $this->actingAsVendor($this->owner, $this->tenant);

    $vendor->postJson(($this->url)('/ai-price'), ['country_id' => $this->sa->id])->assertStatus(202)->assertJsonPath('data.quota.remaining', 1);
    $vendor->postJson(($this->url)('/ai-social'), ['platforms' => ['instagram'], 'locales' => ['en']])->assertStatus(202)->assertJsonPath('data.quota.reached', true);
    $vendor->postJson(($this->url)('/ai-price'), ['country_id' => $this->sa->id])
        ->assertStatus(429)
        ->assertJsonPath('data.quota.reached', true)
        ->assertJsonPath('message', __('ai::tools.quota.reached', ['max' => 2, 'date' => now()->startOfMonth()->addMonth()->translatedFormat('j M Y')]));

    expect(AiUsageLog::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count())->toBe(2);
});

it('refuses guests and staff without the manage permission', function (): void {
    $this->postJson(($this->url)('/ai-price'), ['country_id' => $this->sa->id])->assertUnauthorized();

    $viewer = catalogStaff($this->tenant, ['catalog.products.view']);
    $this->actingAsVendor($viewer, $this->tenant)->postJson(($this->url)('/ai-price'), ['country_id' => $this->sa->id])->assertForbidden();
    $this->actingAsVendor($viewer, $this->tenant)->getJson(($this->url)('/ai-social'))->assertForbidden();
    $this->actingAsVendor($viewer, $this->tenant)->postJson(($this->url)('/ai-social'), ['platforms' => ['x'], 'locales' => ['en']])->assertForbidden();
    Http::assertNothingSent();
});

it('keeps another store\'s products out of reach', function (): void {
    [$other] = catalogStore('aitools-o-'.Str::lower(Str::random(6)));
    $foreign = storeProduct($other, Product::factory()->create()->id);

    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson($this->tenantUrl($this->tenant, 'admin/catalog/products/'.($foreign->id + 1000).'/ai-price'), ['country_id' => $this->sa->id])
        ->assertNotFound();
    Http::assertNothingSent();
});

it('shows the tools enabled when their provider is connected and disabled with the reason when it is not', function (): void {
    // Header buttons open the shared remote modals of the card ⋯ menu (decision #218).
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/edit'))
        ->assertOk()
        ->assertSee('data-remote-modal="product-price-modal"', false)
        ->assertSee('data-remote-modal="product-social-modal"', false)
        ->assertSee('id="product-price-modal"', false);
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/actions/price'))
        ->assertOk()
        ->assertSee('data-pa-price', false)
        ->assertDontSee('data-locked', false);

    config(['ai.providers.openai.api_key' => null]);
    app()->forgetScopedInstances();

    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/edit'))
        ->assertOk()
        ->assertSee(__('ai::tools.price_finder.open'))
        ->assertSee(__('ai::providers.unavailable.not_configured'))
        ->assertDontSee('data-remote-modal="product-price-modal"', false);
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/actions/price'))
        ->assertOk()
        ->assertSee('data-locked', false)
        ->assertSee(__('ai::providers.unavailable.not_configured'));

    // Even a forged request cannot start a run.
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/ai-price'), ['country_id' => $this->sa->id])->assertStatus(503);
    Http::assertNothingSent();
});

it('composes a post inside the platform limit', function (): void {
    $text = SocialPostService::compose(str_repeat('a', 300), ['#one', '#two'], 'https://s.test/p/1', 280);

    expect(mb_strlen($text))->toBeLessThanOrEqual(280)->and($text)->toEndWith('https://s.test/p/1')->not->toContain('#one');
});
