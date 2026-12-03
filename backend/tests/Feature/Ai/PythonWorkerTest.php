<?php

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiCapability;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Enums\AiFeature;
use App\Modules\Ai\Enums\AiProvider;
use App\Modules\Ai\Enums\AiRunStatus;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Models\AiUsageLog;
use App\Modules\Ai\Models\ProductImageEmbedding;
use App\Modules\Ai\Models\StoreProductPriceData;
use App\Modules\Ai\Models\TrustedRetailer;
use App\Modules\Ai\Repositories\Contracts\ImageEmbeddingRepositoryContract;
use App\Modules\Ai\Services\ImageSearch\ImageEmbedder;
use App\Modules\Ai\Services\PriceFinder\PriceFinderService;
use App\Modules\Ai\Services\Providers\AiCapabilityMap;
use App\Modules\Ai\Services\Providers\AiClientFactory;
use App\Modules\Ai\Services\Providers\AiSession;
use App\Modules\Ai\Services\Worker\PythonWorkerClient;
use App\Modules\Ai\Support\AiActions;
use App\Modules\Catalog\Models\Product;
use App\Modules\Integrations\Enums\IntegrationSection;
use App\Modules\Integrations\Services\IntegrationSettingsService;
use App\Modules\Localization\Models\Currency;
use App\Modules\Localization\Services\TenantLanguageService;
use App\Shared\Money\Money;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

require_once __DIR__.'/../Catalog/Vendor/VendorCatalogHelpers.php';
require_once __DIR__.'/../Integrations/IntegrationsHelpers.php';

/*
| Python AI worker (decision #215), worker faked with Http::fake: the one client
| (secret header, typed DTOs, errors), capability map with the "Local" provider and its
| per-action labels, availability from the worker's health report, the scraper price path
| with a text-only matcher (FreeLLMAPI) where prices always come from the scraped page,
| the CLIP index key, the admin "Check connection" (secret mismatch) and the secret
| rotation. Images, voice-over and video are OpenAI only (client, 2026-12-03).
*/

const PYTHON_WORKER_URL = 'http://127.0.0.1:8017';

function pythonWorkerHealth(array $overrides = []): array
{
    return ['ok' => true, 'version' => '1.0.0', 'capabilities' => array_replace_recursive([
        'scraper' => ['available' => true, 'engine' => 'ddgs'],
        'image_embeddings' => ['available' => true, 'loaded' => true, 'model' => 'clip:ViT-B-32/laion2b_s34b_b79k', 'dims' => 512, 'error' => null],
    ], $overrides)];
}

beforeEach(function (): void {
    Sleep::fake();
    Notification::fake();
    Http::preventStrayRequests();
    Cache::flush();
    config([
        'ai.providers.local' => ['base_url' => PYTHON_WORKER_URL, 'api_key' => 'worker-secret-'.Str::random(8), 'timeout' => 20, 'long_timeout' => 300],
        'ai.providers.openai.api_key' => null,
        'ai.providers.freellmapi' => ['base_url' => 'http://llm.local:3001/v1', 'api_key' => null, 'model' => 'auto'],
    ]);
});

it('offers the worker only for the actions it can run, named after its engine', function (): void {
    // Images, voice-over (and video ads) are OpenAI only.
    foreach ([AiAction::SocialImage, AiAction::AdImages, AiAction::AiLogo, AiAction::AdVoiceOver] as $action) {
        expect(AiCapabilityMap::options($action))->toBe(['openai' => AiProvider::OpenAi->label()]);
    }

    expect(AiCapabilityMap::options(AiAction::PriceSearch))->toHaveKeys(['openai', 'local'])
        ->and(AiCapabilityMap::options(AiAction::PriceSearch)['local'])->toBe(__('ai::providers.local_labels.price_search'))
        ->and(AiCapabilityMap::options(AiAction::PriceSearch))->not->toHaveKey('freellmapi')
        ->and(AiCapabilityMap::options(AiAction::PriceFinder))->toHaveKeys(['openai', 'freellmapi'])
        ->and(AiCapabilityMap::options(AiAction::ImageSearch))->toHaveKeys(['openai', 'local'])
        ->and(AiCapabilityMap::supports(AiAction::SocialCaption, AiProvider::Local))->toBeFalse()
        ->and(AiCapabilityMap::reason(AiAction::ImageSearch, AiProvider::FreeLlmApi))->toBe(__('ai::providers.missing.vision', ['provider' => AiProvider::FreeLlmApi->label()]));
});

it('sends the shared secret and reads the health report, cached for a minute', function (): void {
    Http::fake([PYTHON_WORKER_URL.'/health' => Http::response(pythonWorkerHealth(['image_embeddings' => ['available' => false, 'loaded' => false]]))]);
    $client = app(PythonWorkerClient::class);

    $health = $client->health();
    $client->health();

    Http::assertSentCount(1);
    Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('X-Worker-Secret', config('ai.providers.local.api_key')));
    expect($health->reachable)->toBeTrue()
        ->and($health->can(AiCapability::Scraping))->toBeTrue()
        ->and($health->can(AiCapability::ImageEmbeddings))->toBeFalse()
        ->and($health->can(AiCapability::Speech))->toBeFalse();
});

it('makes a worker action available only while the worker reports its capability', function (): void {
    config([AiAction::ImageSearch->configPath() => 'local', AiAction::PriceSearch->configPath() => 'local']);
    Http::fake([PYTHON_WORKER_URL.'/health' => Http::response(pythonWorkerHealth(['image_embeddings' => ['available' => false]]))]);

    expect(AiActions::reason(AiAction::ImageSearch))->toBe(__('ai::providers.worker.missing.image_embeddings'))
        ->and(AiActions::available(AiAction::PriceSearch))->toBeTrue();
});

it('shows a worker action as paused when the worker does not answer', function (): void {
    config([AiAction::ImageSearch->configPath() => 'local']);
    Http::fake([PYTHON_WORKER_URL.'/health' => Http::failedConnection()]);

    expect(AiActions::reason(AiAction::ImageSearch))->toBe(__('ai::providers.worker.unreachable'));
});

it('treats a worker without a shared secret as not connected', function (): void {
    config(['ai.providers.local.api_key' => null, AiAction::ImageSearch->configPath() => 'local']);
    Http::fake();

    expect(AiActions::reason(AiAction::ImageSearch))->toBe(__('ai::providers.unavailable.not_configured'));
    Http::assertNothingSent();
});

it('maps worker failures to typed AI errors', function (): void {
    Http::fake([PYTHON_WORKER_URL.'/v1/price-search' => Http::response(['detail' => 'Web search is unavailable'], 503)]);

    expect(fn () => app(PythonWorkerClient::class)->searchPrices('Phone', 'SA', []))
        ->toThrow(fn (AiRequestException $exception) => expect($exception->type)->toBe(AiErrorType::Unavailable)->and($exception->detail)->toContain('Web search is unavailable'));
});

it('never routes images or voice-over to the worker, even from a stale saved setting', function (): void {
    config([AiAction::SocialImage->configPath() => 'local', AiAction::AdVoiceOver->configPath() => 'local']);
    $factory = app(AiClientFactory::class);

    expect($factory->providerFor(AiAction::SocialImage))->toBe(AiProvider::OpenAi)
        ->and($factory->providerFor(AiAction::AdVoiceOver))->toBe(AiProvider::OpenAi);
});

it('sends provider credentials only per request, never as worker settings', function (): void {
    config(['ai.providers.openai.api_key' => 'sk-test-only', 'ai.providers.openai.base_url' => 'https://api.openai.test/v1']);

    expect(PythonWorkerClient::providerCredentials(app(AiClientFactory::class)->config(AiAction::PriceFinder)))
        ->toMatchArray(['provider' => 'openai', 'base_url' => 'https://api.openai.test/v1', 'api_key' => 'sk-test-only'])
        ->and(file_get_contents(base_path('../python/worker.env.example')))->not->toMatch('/OPENAI|FREELLM|API_KEY|TOKEN/i');
});

it('indexes images with CLIP under their own key and never compares vectors of another model', function (): void {
    config([AiAction::ImageSearch->configPath() => 'local']);
    Http::fake([PYTHON_WORKER_URL.'/v1/embeddings/image' => Http::response(['model' => 'clip:ViT-B-32/laion2b_s34b_b79k', 'dims' => 3, 'vector' => [1, 0, 0]])]);
    $session = new AiSession(app(AiClientFactory::class), AiAction::ImageSearch);

    expect(ImageEmbedder::indexModel())->toBe('clip-vit-b-32@512')
        ->and(app(ImageEmbedder::class)->embedWith($session, 'JPEG', 'image/jpeg'))->toBe(['description' => '', 'vector' => [1.0, 0.0, 0.0]]);

    $product = Product::factory()->create();
    ProductImageEmbedding::query()->create(['product_id' => $product->id, 'path' => 'a.jpg', 'source_hash' => sha1('a'), 'description' => '', 'embedding' => json_encode([1, 0, 0]), 'dims' => 3, 'model' => 'clip-vit-b-32@512']);
    ProductImageEmbedding::query()->create(['product_id' => $product->id, 'path' => 'b.jpg', 'source_hash' => sha1('b'), 'description' => 'x', 'embedding' => json_encode([1, 0, 0]), 'dims' => 3, 'model' => 'text-embedding-3-small@256']);
    $seen = [];
    app(ImageEmbeddingRepositoryContract::class)->eachVector(true, [$product->id], function (int $id, array $vector) use (&$seen): void {
        $seen[] = $id;
    }, 'clip-vit-b-32@512');

    expect($seen)->toBe([$product->id]);
});

describe('price data through the Python scraper', function (): void {
    beforeEach(function (): void {
        config([AiAction::PriceSearch->configPath() => 'local', AiAction::PriceFinder->configPath() => 'freellmapi']);
        [$this->tenant, $this->owner, $this->sa] = catalogStore('pyprice-'.Str::lower(Str::random(6)));
        $this->tenant->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());
        $this->central = Product::factory()->create(['name' => ['en' => 'Wireless Earbuds Pro'], 'base_price' => Money::of('24.00')]);
        $this->product = storeProduct($this->tenant, $this->central->id);
        $this->url = fn (string $path) => $this->tenantUrl($this->tenant, 'admin/catalog/products/'.$this->product->id.$path);
        Currency::query()->updateOrCreate(['code' => 'SAR'], ['name' => ['en' => 'Saudi Riyal', 'ar' => 'ريال سعودي'], 'symbol' => 'SAR', 'decimals' => 2, 'rate' => '3.750000', 'is_active' => true, 'is_base' => false, 'rate_synced_at' => now()]);

        foreach (['amazon.sa', 'noon.com', 'jarir.com'] as $domain) {
            TrustedRetailer::query()->firstOrCreate(['country_id' => $this->sa->id, 'domain' => $domain], ['name' => $domain]);
        }

        $this->offers = [
            ['store' => 'amazon.sa', 'title' => 'Wireless Earbuds Pro', 'price' => 150, 'currency' => 'SAR', 'url' => 'https://www.amazon.sa/dp/B01', 'source' => 'jsonld', 'availability' => 'https://schema.org/InStock'],
            ['store' => 'noon.com', 'title' => 'Wireless Earbuds Pro (Black)', 'price' => 157.5, 'currency' => 'SAR', 'url' => 'https://www.noon.com/saudi-en/p/N1', 'source' => 'meta'],
            ['store' => 'jarir.com', 'title' => 'Earbuds Pro charging case', 'price' => 45, 'currency' => 'SAR', 'url' => 'https://www.jarir.com/case.html', 'source' => 'snippet'],
        ];
    });

    it('lets a text-only provider pick the scraped offers and keeps the page prices', function (): void {
        Http::fake([
            PYTHON_WORKER_URL.'/health' => Http::response(pythonWorkerHealth()),
            PYTHON_WORKER_URL.'/v1/price-search' => Http::response(['query' => 'Wireless Earbuds Pro', 'offers' => $this->offers, 'fetched' => [], 'queries' => [], 'skipped_robots' => 0]),
            // The model tries to "correct" a price: ignored, prices come from the candidates.
            'llm.local:3001/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode(['matches' => [
                ['candidate' => 0, 'is_same_product' => true, 'match_confidence' => 0.95, 'condition' => 'new', 'in_stock' => true, 'price' => 1],
                ['candidate' => 1, 'is_same_product' => true, 'match_confidence' => 0.9, 'condition' => 'new', 'in_stock' => null],
                ['candidate' => 2, 'is_same_product' => false, 'match_confidence' => 0.2, 'condition' => 'new', 'in_stock' => true],
            ]])]]], 'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 20]]),
        ]);
        $vendor = $this->actingAsVendor($this->owner, $this->tenant);

        $vendor->postJson(($this->url)('/ai-price'), ['country_id' => $this->sa->id])->assertStatus(202);

        $vendor->getJson(($this->url)('/ai-price?country_id='.$this->sa->id))
            ->assertOk()
            ->assertJsonPath('data.price.status', 'ready')
            ->assertJsonPath('data.price.result.sample_size', 2)
            ->assertJsonPath('data.price.result.min', '$40.00')
            ->assertJsonPath('data.price.result.max', '$42.00');
        Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/v1/price-search') && $request['country'] === 'SA' && in_array('noon.com', $request['domains'], true));
        expect(AiUsageLog::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->where('feature', AiFeature::PriceFinder)->value('provider'))->toBe('freellmapi');
    });

    it('scrapes, then stops at the match step with the reason when no LLM is connected', function (): void {
        config([AiAction::PriceFinder->configPath() => 'openai']);
        Http::fake([
            PYTHON_WORKER_URL.'/health' => Http::response(pythonWorkerHealth()),
            PYTHON_WORKER_URL.'/v1/price-search' => Http::response(['offers' => $this->offers]),
        ]);

        expect(AiActions::reason(...AiActions::priceFinder()))->toBe(__('ai::providers.unavailable.not_configured'));

        $row = $this->tenant->run(fn () => StoreProductPriceData::query()->create(['store_product_id' => $this->product->id, 'country_id' => $this->sa->id, 'status' => AiRunStatus::Queued, 'requested_at' => now()]));
        $this->tenant->run(fn () => app(PriceFinderService::class)->run($row->id));

        $row = $this->tenant->run(fn () => $row->fresh());
        expect($row->status)->toBe(AiRunStatus::Failed)
            ->and($row->error)->toBe(__('ai::providers.unavailable.not_configured'));
        Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/v1/price-search'));
        expect(AiUsageLog::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count())->toBe(0);
    });
});

it('checks the worker connection from the admin and lists its capabilities', function (): void {
    $admin = integrationsAdmin('integrations.manage');
    $this->useSettings(IntegrationSection::Ai, ['local_base_url' => PYTHON_WORKER_URL, 'local_api_key' => 'right-secret']);
    Http::fake([PYTHON_WORKER_URL.'/health' => fn (HttpRequest $request) => $request->header('X-Worker-Secret')[0] === 'right-secret'
        ? Http::response(pythonWorkerHealth(['image_embeddings' => ['available' => false, 'loaded' => false, 'error' => 'OSError']]))
        : Http::response(['detail' => 'Invalid worker secret'], 401)]);

    $this->actingAs($admin, 'admin')->get($this->centralUrl('/admin/integrations/ai'))
        ->assertOk()
        ->assertSee(__('integrations::admin.sections.ai.worker_title'))
        ->assertSee('data-test-target="local"', false);

    $this->actingAs($admin, 'admin')->postJson($this->centralUrl('/admin/integrations/ai/test'), ['target' => 'local'])
        ->assertOk()
        ->assertJsonPath('data.status', 'connected')
        ->assertJsonPath('data.detail', fn (string $detail): bool => str_contains($detail, '✓ '.__('ai::providers.worker.capabilities.scraper')) && str_contains($detail, '✗ '.__('ai::providers.worker.capabilities.image_embeddings')));

    $this->useSettings(IntegrationSection::Ai, ['local_base_url' => PYTHON_WORKER_URL, 'local_api_key' => 'wrong-secret']);
    $this->actingAs($admin, 'admin')->postJson($this->centralUrl('/admin/integrations/ai/test'), ['target' => 'local'])
        ->assertUnprocessable()
        ->assertJsonPath('data.error', 'auth_failed')
        ->assertJsonPath('data.detail', __('ai::providers.worker.secret_mismatch'));
});

it('rotates the worker secret, stores it encrypted and shows it once to copy into worker.env', function (): void {
    $admin = integrationsAdmin('integrations.manage');
    $this->useSettings(IntegrationSection::Ai, ['local_base_url' => PYTHON_WORKER_URL, 'local_api_key' => 'old-secret']);
    Http::fake([PYTHON_WORKER_URL.'/health' => Http::response(pythonWorkerHealth())]);

    $response = $this->actingAs($admin, 'admin')->post($this->centralUrl('/admin/integrations/ai/worker-secret'));

    $secret = session('worker_secret');
    $response->assertRedirect();
    expect($secret)->toBeString()->toHaveLength(48)
        ->and(app(IntegrationSettingsService::class)->values(IntegrationSection::Ai)['local_api_key'] ?? null)->toBe($secret)
        ->and(DB::table('integration_settings')->where('value', 'like', '%'.$secret.'%')->exists())->toBeFalse();

    $this->actingAs($admin, 'admin')->withSession(['worker_secret' => $secret])->get($this->centralUrl('/admin/integrations/ai'))
        ->assertOk()
        ->assertSee('NOGRGR_WORKER_SECRET='.$secret, false);
});

it('lets only integration managers rotate the worker secret', function (): void {
    $viewer = integrationsAdmin('integrations.view');

    $this->actingAs($viewer, 'admin')->post($this->centralUrl('/admin/integrations/ai/worker-secret'))->assertForbidden();
});
