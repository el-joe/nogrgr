<?php

use App\Modules\Ai\Enums\AiFeature;
use App\Modules\Ai\Enums\VideoAdStatus;
use App\Modules\Ai\Jobs\GenerateVideoAd;
use App\Modules\Ai\Models\AiUsageLog;
use App\Modules\Ai\Models\VideoAd;
use App\Modules\Ai\Services\Providers\AiClientFactory;
use App\Modules\Ai\Services\VideoAds\VideoAdGenerator;
use App\Modules\Ai\Services\VideoAds\VideoAdStudioService;
use App\Modules\Catalog\Models\Product;
use App\Modules\Localization\Services\TenantLanguageService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

require_once __DIR__.'/../Catalog/Vendor/VendorCatalogHelpers.php';

/*
| "Create your Ad" Ad Studio modal (approved design 345:11453, decision #219): the remote
| fragment (disabled with reason / ready), script draft (`ad_script`, not metered), extra
| AI scenes (`ad_images` → ai_calls), uploads, free cached voice samples, the music
| library, Generate from the edited steps (voice via VoiceOverEngine, music mixed by
| ffmpeg, one `video_ad` credit only on success), Cancel render (no credit), free size
| exports, .srt captions. OpenAI through Http::fake, ffmpeg through Process::fake.
*/

beforeEach(function (): void {
    Sleep::fake();
    Storage::fake('public');
    Http::preventStrayRequests();
    config([
        'ai.providers.openai.api_key' => 'sk-test-key',
        'ai.providers.openai.base_url' => 'https://api.openai.com/v1',
        'ai.providers.openai.model' => 'gpt-test',
        'ai.video_ads.ffmpeg' => PHP_BINARY,
    ]);
    $png = base64_encode(UploadedFile::fake()->image('s.png', 32, 48)->getContent());
    Http::fake([
        'api.openai.com/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => json_encode([
                'headline' => 'Silence the noise',
                'scenes' => [
                    ['role' => 'hook', 'voice' => 'Tired of noise on your commute?', 'text' => 'SILENCE THE NOISE', 'visual' => 'Commuter on a busy train'],
                    ['role' => 'product', 'voice' => 'Meet Studio Pro.', 'text' => 'Adaptive ANC', 'visual' => 'Headphones close-up'],
                    ['role' => 'cta', 'voice' => 'Shop now.', 'text' => 'Shop now', 'visual' => 'Headphones on a podium'],
                ],
                'caption' => 'Quiet, anywhere.',
                'hashtags' => ['headphones'],
            ])]]],
            'usage' => ['prompt_tokens' => 80, 'completion_tokens' => 60],
        ]),
        'api.openai.com/v1/images/generations' => Http::response(['data' => [['b64_json' => $png]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 100]]),
        'api.openai.com/v1/audio/speech' => Http::response('ID3-fake-mp3', 200, ['Content-Type' => 'audio/mpeg']),
    ]);
    Process::fake(function (PendingProcess $process) {
        $command = (array) $process->command;
        file_put_contents((string) end($command), 'rendered');

        return Process::result();
    });

    [$this->tenant, $this->owner] = catalogStore('adstudio-m-'.Str::lower(Str::random(6)));
    $this->tenant->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());
    $this->product = storeProduct($this->tenant, Product::factory()->create(['name' => ['en' => 'Studio Pro Headphones']])->id);
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/marketing/ads'.$path);
    $this->images = $this->tenant->run(fn (): array => array_map(function (int $index): string {
        $name = Str::uuid()->toString().'.png';
        Storage::disk('public')->put('ai-ads/drafts/'.$name, UploadedFile::fake()->image('scene-'.$index.'.png', 60, 80)->getContent());

        return 'draft:'.$name;
    }, [1, 2, 3]));
    $this->payload = fn (array $overrides = []) => array_merge([
        'product_id' => $this->product->id,
        'format' => 'video',
        'aspect' => '9:16',
        'duration' => 15,
        'locale' => 'en',
        'goal' => 'sales',
        'placements' => ['instagram', 'tiktok', 'youtube'],
        'scenes' => [
            ['role' => 'hook', 'voice' => 'Tired of noise on your commute?', 'text' => 'SILENCE THE NOISE'],
            ['role' => 'product', 'voice' => 'Meet Studio Pro, adaptive noise cancelling.', 'text' => 'Adaptive ANC'],
            ['role' => 'cta', 'voice' => 'Order now, delivered to your door.', 'text' => 'Shop now'],
        ],
        'script_edited' => true,
        'voice' => 'marin',
        'voice_locale' => 'en',
        'voice_speed' => '1.0',
        'images' => $this->images,
        'music' => 'city-lights',
        'music_volume' => 30,
    ], $overrides);
    $this->usage = fn (?AiFeature $feature = null): int => AiUsageLog::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->when($feature !== null, fn ($query) => $query->where('feature', $feature))->count();
});

it('renders the studio fragment for a product, and the disabled reason without providers', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant);

    $this->get(($this->url)('/studio?product='.$this->product->id))->assertOk()
        ->assertSee('data-ad-studio-root', false)
        ->assertSee('data-modal-footer', false)
        ->assertSee(__('ai::ad_studio.studio.steps.music'))
        ->assertSee('Studio Pro Headphones')
        ->assertDontSee('data-ads-disabled', false);

    config(['ai.providers.openai.api_key' => '']);
    app()->forgetInstance(AiClientFactory::class);

    $this->get(($this->url)('/studio?product='.$this->product->id))->assertOk()
        ->assertSee('data-ads-disabled', false)
        ->assertSee(__('ai::ad_studio.studio.disabled.title'))
        ->assertSee('data-locked', false);

    $this->get(($this->url)('/studio?product='.($this->product->id + 999)))->assertNotFound();
});

it('drafts a script on the ad_script action without using a video credit', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->url)('/studio/script'), ['product_id' => $this->product->id, 'format' => 'video', 'duration' => 15, 'locale' => 'en', 'goal' => 'sales', 'placements' => ['tiktok']])
        ->assertOk()
        ->assertJsonPath('data.script.scenes.0.role', 'hook')
        ->assertJsonPath('data.script.scenes.0.text', 'SILENCE THE NOISE')
        ->assertJsonCount(3, 'data.script.scenes');

    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/chat/completions') && str_contains(json_encode($request->data()), 'hook, product, cta'));
    expect(($this->usage)(AiFeature::AdScript))->toBe(1)->and(($this->usage)(AiFeature::VideoAd))->toBe(0);
    $this->tenant->run(fn () => expect(app(VideoAdStudioService::class)->quota($this->tenant->id)->used)->toBe(0));
});

it('generates two more AI scenes against ai_calls and accepts image uploads only', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant);

    $images = $this->postJson(($this->url)('/studio/images'), ['product_id' => $this->product->id, 'format' => 'video', 'aspect' => '9:16', 'count' => 2])
        ->assertOk()
        ->assertJsonCount(2, 'data.images')
        ->json('data.images');

    expect($images[0]['ref'])->toStartWith('draft:')->and($images[0]['label'])->toBe(__('ai::ad_studio.studio.images.styles.lifestyle'))
        ->and(($this->usage)(AiFeature::AdImages))->toBe(1);
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/images/generations') && $request['size'] === '1024x1536');

    $this->post(($this->url)('/studio/upload'), ['product_id' => $this->product->id, 'image' => UploadedFile::fake()->image('a.jpg', 400, 500)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.image.ref', fn (string $ref): bool => str_starts_with($ref, 'draft:'));
    $this->post(($this->url)('/studio/upload'), ['product_id' => $this->product->id, 'image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['image']);
    $this->post(($this->url)('/studio/upload'), ['product_id' => $this->product->id, 'image' => UploadedFile::fake()->image('big.png')->size(11000)], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['image']);
});

it('plays a free voice sample once per voice and language, and serves the music library', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant);

    $first = $this->getJson(($this->url)('/studio/sample?voice=marin&locale=en'))->assertOk()->json('data.url');
    $second = $this->getJson(($this->url)('/studio/sample?voice=marin&locale=en'))->assertOk()->json('data.url');

    expect($first)->toBe($second)->and(($this->usage)())->toBe(0);
    Http::assertSentCount(1);
    $this->getJson(($this->url)('/studio/sample?voice=robot&locale=en'))->assertStatus(503);

    $this->get(($this->url)('/studio/music/city-lights'))->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
    $this->get(($this->url)('/studio/music/not-a-track'))->assertNotFound();
});

it('renders an ad from the edited steps with voice-over and music for one video credit', function (): void {
    Notification::fake();
    Queue::fake();
    $this->actingAsVendor($this->owner, $this->tenant);
    $id = $this->postJson(($this->url)(), ($this->payload)())->assertOk()->json('data.ad.id');

    $this->tenant->run(fn () => (new GenerateVideoAd($id))->handle(app(VideoAdGenerator::class)));

    $this->tenant->run(function () use ($id): void {
        $ad = VideoAd::query()->findOrFail($id);
        expect($ad->status)->toBe(VideoAdStatus::Ready)
            ->and($ad->frames)->toHaveCount(3)
            ->and(Storage::disk('public')->exists($ad->video_path))->toBeTrue()
            ->and(Storage::disk('public')->exists((string) $ad->audio_path))->toBeTrue();
    });
    // The vendor's script and images are used as they are: only the voice-over is asked for.
    Http::assertSentCount(1);
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/audio/speech') && $request['voice'] === 'marin' && str_contains((string) $request['input'], 'Tired of noise'));
    Process::assertRan(fn (PendingProcess $process): bool => in_array('libx264', (array) $process->command, true) && collect((array) $process->command)->contains(fn (string $part): bool => str_ends_with($part, 'city-lights.mp3')));
    expect(($this->usage)(AiFeature::VideoAd))->toBe(1);

    $this->getJson(($this->url)('/'.$id))->assertOk()
        ->assertJsonPath('data.ad.format', 'video')
        ->assertJsonPath('data.ad.music_track', 'city-lights')
        ->assertJsonPath('data.ad.scenes.0.text', 'SILENCE THE NOISE')
        ->assertJsonPath('data.ad.urls.srt', fn (string $url): bool => str_ends_with($url, '/export/srt'));

    $this->get(($this->url)('/'.$id.'/export/srt'))->assertOk()->assertSee('00:00:00,000 --> 00:00:03,000', false)->assertSee('Tired of noise on your commute?');
    $this->get(($this->url)('/'.$id.'/export/cover'))->assertOk()->assertDownload('ad-'.$id.'-cover.jpg');

    // "Also export" 1:1 = a free re-render (voice reused, no new credit).
    $copy = $this->postJson(($this->url)('/'.$id.'/export-size'), ['aspect' => '1:1'])->assertOk()->json('data.ad.id');
    $this->tenant->run(fn () => app(VideoAdGenerator::class)->generate($copy));
    $this->tenant->run(fn () => expect(VideoAd::query()->findOrFail($copy)->status)->toBe(VideoAdStatus::Ready)->and(VideoAd::query()->findOrFail($id)->exports)->toBe(['1:1' => $copy]));
    expect(($this->usage)(AiFeature::VideoAd))->toBe(1);
    Http::assertSentCount(1);

    // "Edit & re-render" = version 2 of the same chain.
    $v2 = $this->postJson(($this->url)(), ($this->payload)(['parent_id' => $id]))->assertOk()->json('data.ad.version');
    expect($v2)->toBe(2);
    $this->getJson(($this->url)('/'.$id.'/versions'))->assertOk()->assertJsonCount(2, 'data.versions');
});

it('cancels a render without using a credit', function (): void {
    Queue::fake();
    $this->actingAsVendor($this->owner, $this->tenant);
    $id = $this->postJson(($this->url)(), ($this->payload)())->assertOk()->json('data.ad.id');

    $this->postJson(($this->url)('/'.$id.'/cancel'))->assertOk();
    $this->tenant->run(fn () => app(VideoAdGenerator::class)->generate($id));

    $this->tenant->run(fn () => expect(VideoAd::query()->findOrFail($id)->status)->toBe(VideoAdStatus::Failed));
    expect(($this->usage)())->toBe(0);
    Http::assertNothingSent();
    $this->postJson(($this->url)('/'.$id.'/cancel'))->assertUnprocessable();
});

it('makes an image ad as a set of three banners without voice or music', function (): void {
    Queue::fake();
    $this->actingAsVendor($this->owner, $this->tenant);
    $id = $this->postJson(($this->url)(), ($this->payload)(['format' => 'image', 'aspect' => null, 'images' => [$this->images[0]]]))->assertOk()->json('data.ad.id');

    $this->tenant->run(fn () => app(VideoAdGenerator::class)->generate($id));

    $this->tenant->run(function () use ($id): void {
        $ad = VideoAd::query()->findOrFail($id);
        expect($ad->status)->toBe(VideoAdStatus::Ready)->and($ad->frames)->toHaveCount(3)->and($ad->audio_path)->toBeNull()->and($ad->music_track)->toBeNull();
    });
    Http::assertNothingSent();
    $this->get(($this->url)('/'.$id.'/download'))->assertOk()->assertDownload('ad-'.$id.'.zip');
});
