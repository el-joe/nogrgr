<?php

namespace App\Modules\Ai\Services\VideoAds;

use App\Modules\Ai\DTOs\AiUsageContext;
use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiFeature;
use App\Modules\Ai\Enums\VideoAdAspect;
use App\Modules\Ai\Enums\VideoAdFormat;
use App\Modules\Ai\Enums\VideoAdGoal;
use App\Modules\Ai\Enums\VideoAdPlacement;
use App\Modules\Ai\Enums\VideoAdSceneRole;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Http\Requests\Vendor\StudioAdRequest;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use App\Modules\Ai\Services\Providers\AiActionRunner;
use App\Modules\Ai\Services\Providers\AiClientFactory;
use App\Modules\Ai\Services\Providers\AiSession;
use App\Modules\Ai\Services\VideoAds\Music\AdMusicLibrary;
use App\Modules\Ai\Services\VideoAds\Voice\VoiceOption;
use App\Modules\Ai\Services\VideoAds\Voice\VoiceOverEngine;
use App\Modules\Ai\Services\VideoAds\Voice\VoiceOverRequest;
use App\Modules\Ai\Support\AiActions;
use App\Modules\Ai\Support\VideoAdLive;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Shared\Services\BaseService;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * "Create your Ad" Ad Studio (approved design 345:11453, decision #219): everything the
 * modal needs before Generate — its data (product, gallery, languages, voices, music,
 * per-step availability with reasons, credits, the store's ads), the AI script draft
 * (`ad_script`, not metered), "Generate 2 more" scenes (`ad_images`, counted against the
 * shared `ai_calls` quota), uploads, free voice samples (cached per voice + language) and
 * the music previews. Generate / progress / result / history: VideoAdStudioService.
 */
class AdStudioService extends BaseService
{
    /** Looks of the AI scenes, cycled by "Generate 2 more". */
    public const SCENE_STYLES = ['lifestyle', 'studio', 'outdoor', 'flatlay'];

    public function __construct(
        private readonly StoreProductRepositoryContract $products,
        private readonly StoreCatalogReader $reader,
        private readonly AdStudioAssets $assets,
        private readonly AdMusicLibrary $music,
        private readonly VoiceOverEngine $voices,
        private readonly AiActionRunner $runner,
        private readonly AdScriptWriter $writer,
        private readonly ProductAiTranslationService $languages,
        private readonly VideoAdStudioService $studio,
        private readonly VideoAdRenderer $renderer,
    ) {}

    public function product(int $id): StoreProduct
    {
        $product = $this->products->find($id);

        if (! $product instanceof StoreProduct) {
            throw new DomainException((string) __('ai::ad_studio.errors.product_missing'));
        }

        return $product;
    }

    /**
     * Per step: null = can run, else the reason shown on the step (decision #187).
     *
     * @return array{script: string|null, voice: string|null, images: string|null, render: bool, disabled: string|null, disabled_title: string|null}
     */
    public function availability(int $tenantId): array
    {
        $script = AiActions::reason(AiAction::AdScript);
        $images = AiActions::reason(AiAction::AdImages);
        $voice = $this->voices->unavailableReason();
        $quota = $this->studio->quota($tenantId);
        $disabled = null;
        $title = null;

        if ($quota->max === 0) {
            $title = (string) __('ai::ad_studio.studio.disabled.title');
            $disabled = (string) __('ai::ad_studio.studio.disabled.no_credits');
        } elseif ($script !== null && $images !== null && $voice !== null) {
            $title = (string) __('ai::ad_studio.studio.disabled.title');
            $disabled = (string) __('ai::ad_studio.studio.disabled.no_providers', ['reason' => $script]);
        } elseif ($quota->reached()) {
            $title = (string) __('ai::ad_studio.studio.disabled.limit_title');
            $disabled = (string) __('ai::ad_studio.studio.disabled.limit', ['max' => (int) $quota->max, 'date' => $quota->resetsAt->translatedFormat('j M Y')]);
        }

        return ['script' => $script, 'voice' => $voice, 'images' => $images, 'render' => $this->renderer->available(), 'disabled' => $disabled, 'disabled_title' => $title];
    }

    /**
     * Data of the modal fragment for one product (or the product picker without one).
     *
     * @return array<string, mixed>
     */
    public function modal(?StoreProduct $product, int $tenantId, bool $canManage, ?int $openAd = null): array
    {
        $languages = $this->languages->storeLanguages();
        $locale = array_key_exists(app()->getLocale(), $languages) ? app()->getLocale() : (array_key_first($languages) ?? app()->getLocale());
        $view = $product instanceof StoreProduct ? $this->reader->view($product) : null;
        $quota = $this->studio->quota($tenantId);
        $active = $product instanceof StoreProduct ? $this->studio->activeFor($product->id) : null;

        return [
            'product' => $product instanceof StoreProduct && $view !== null ? [
                'id' => $product->id,
                'name' => $view->name,
                'image' => $view->primaryImageUrl(),
                'summary' => $view->summary !== null ? mb_substr(strip_tags($view->summary), 0, 300) : null,
            ] : null,
            'gallery' => $product instanceof StoreProduct && $view !== null ? $this->assets->gallery($product, $view) : [],
            'languages' => $languages,
            'locale' => $locale,
            'formats' => [
                ['value' => VideoAdFormat::Video->value, 'aspect' => VideoAdAspect::Vertical->value, 'label' => __('ai::ad_studio.studio.formats.video_9_16'), 'hint' => __('ai::ad_studio.studio.formats.hint_9_16')],
                ['value' => VideoAdFormat::Video->value, 'aspect' => VideoAdAspect::Square->value, 'label' => __('ai::ad_studio.studio.formats.video_1_1'), 'hint' => __('ai::ad_studio.studio.formats.hint_1_1')],
                ['value' => VideoAdFormat::Video->value, 'aspect' => VideoAdAspect::Landscape->value, 'label' => __('ai::ad_studio.studio.formats.video_16_9'), 'hint' => __('ai::ad_studio.studio.formats.hint_16_9')],
                ['value' => VideoAdFormat::Image->value, 'aspect' => VideoAdAspect::Portrait->value, 'label' => __('ai::ad_studio.studio.formats.image'), 'hint' => __('ai::ad_studio.studio.formats.hint_image')],
            ],
            'durations' => StudioAdRequest::DURATIONS,
            'goals' => VideoAdGoal::options(),
            'placements' => array_map(static fn (VideoAdPlacement $placement): array => ['value' => $placement->value, 'label' => $placement->label()], VideoAdPlacement::cases()),
            'roles' => array_combine(array_map(static fn (VideoAdSceneRole $role): string => $role->value, VideoAdSceneRole::cases()), array_map(static fn (VideoAdSceneRole $role): string => $role->label(), VideoAdSceneRole::cases())),
            'plans' => array_combine(StudioAdRequest::DURATIONS, array_map(static fn (int $duration): array => [
                'roles' => array_map(static fn (VideoAdSceneRole $role): string => $role->value, VideoAdSceneRole::plan($duration)),
                'timings' => VideoAdSceneRole::timings($duration),
                'budget' => AdScriptWriter::wordBudget($duration),
            ], StudioAdRequest::DURATIONS)),
            'templates' => $view !== null ? array_combine(StudioAdRequest::DURATIONS, array_map(fn (int $duration): array => array_combine(
                array_map(static fn (VideoAdGoal $goal): string => $goal->value, VideoAdGoal::cases()),
                array_map(static fn (VideoAdGoal $goal): array => AdScriptWriter::template($view->name, $view->summary, $duration, $goal), VideoAdGoal::cases()),
            ), StudioAdRequest::DURATIONS)) : [],
            'voices' => array_map(static fn (VoiceOption $voice): array => $voice->toClient(), array_slice($this->voices->voices(), 0, 5)),
            'voice_engine' => $this->voices->label(),
            'speeds' => ['0.8', '0.9', '1.0', '1.1', '1.2'],
            'moods' => array_combine(AdMusicLibrary::MOODS, array_map(static fn (string $mood): string => (string) __('ai::ad_studio.studio.music.moods.'.$mood), AdMusicLibrary::MOODS)),
            'tracks' => $this->music->tracks(),
            'available' => $this->availability($tenantId),
            'quota' => $quota->toClient() + ['remaining' => $quota->remaining(), 'resets' => $quota->resetsAt->translatedFormat('j M Y')],
            'history' => $this->studio->history($product?->id, $canManage),
            'active' => $active !== null ? $this->studio->present($active, $canManage) : null,
            'open' => $openAd !== null ? $this->studio->presentById($openAd, $canManage) : null,
            'live' => VideoAdLive::config($tenantId),
            'can_manage' => $canManage,
            'image_model' => $this->imageModel(),
            'urls' => [
                'store' => vendor_route('marketing.ads.store'),
                'script' => vendor_route('marketing.ads.studio.script'),
                'images' => vendor_route('marketing.ads.studio.images'),
                'upload' => vendor_route('marketing.ads.studio.upload'),
                'sample' => vendor_route('marketing.ads.studio.sample'),
                'show' => vendor_route('marketing.ads.show', ['ad' => '__ID__']),
                'history' => vendor_route('marketing.ads.studio.history'),
                'products' => vendor_route('marketing.ads.products'),
                'modal' => vendor_route('marketing.ads.studio'),
                'subscription' => Route::has('vendor.finance.subscription') && auth('vendor')->user()?->can('finance.subscription.view') ? vendor_route('finance.subscription') : null,
            ],
        ];
    }

    /**
     * "Regenerate script": scenes of the plan for the step 1 choices (text provider of `ad_script`).
     *
     * @param  list<string>  $placements
     * @return array{headline: string, scenes: list<array{role: string, voice: string, text: string, visual: string}>, caption: string, hashtags: list<string>}
     *
     * @throws AiRequestException|AiQuotaExceededException|DomainException
     */
    public function script(int $productId, VideoAdFormat $format, int $duration, string $locale, VideoAdGoal $goal, array $placements, int $tenantId): array
    {
        if (($reason = AiActions::reason(AiAction::AdScript)) !== null) {
            throw new DomainException($reason);
        }

        $view = $this->reader->view($this->product($productId));

        return $this->runner->run(
            AiAction::AdScript,
            new AiUsageContext(AiFeature::AdScript, $tenantId, 'ad_script:'.$productId),
            fn (AiSession $session): array => $this->writer->write($session->client(AiAction::AdScript), $format, $duration, $locale, $goal, $placements, $view),
            timeout: 90,
        );
    }

    /**
     * "Generate 2 more": AI scenes from the product photo (counted against `ai_calls`).
     *
     * @return list<array{ref: string, url: string, label: string}>
     *
     * @throws AiRequestException|AiQuotaExceededException|DomainException
     */
    public function generateImages(int $productId, VideoAdFormat $format, ?VideoAdAspect $aspect, int $count, int $offset, int $tenantId): array
    {
        if (($reason = AiActions::reason(AiAction::AdImages)) !== null) {
            throw new DomainException($reason);
        }

        $product = $this->product($productId);
        $view = $this->reader->view($product);
        $reference = $this->assets->read($product, 'gallery:0');
        $aspect = $format === VideoAdFormat::Image ? VideoAdAspect::Portrait : ($aspect ?? VideoAdAspect::Vertical);

        return $this->runner->run(
            AiAction::AdImages,
            new AiUsageContext(AiFeature::AdImages, $tenantId, 'ad_images:'.$productId),
            function (AiSession $session) use ($view, $reference, $aspect, $count, $offset): array {
                $images = [];

                for ($index = 0; $index < $count; $index++) {
                    $style = self::SCENE_STYLES[($offset + $index) % count(self::SCENE_STYLES)];
                    $prompt = AdScriptWriter::scenePrompt($view->name, (string) __('ai::ad_studio.studio.images.prompts.'.$style, [], 'en'), $aspect, $reference !== null);
                    $binary = $session->images(AiAction::AdImages, $prompt, $aspect->imageSize(), 1, $reference)[0];
                    $images[] = $this->assets->storeDraft($binary, 'png') + ['label' => (string) __('ai::ad_studio.studio.images.styles.'.$style)];
                }

                return $images;
            },
            timeout: 180,
        );
    }

    /**
     * @return array{ref: string, url: string, label: string}
     */
    public function upload(int $productId, UploadedFile $file): array
    {
        $this->product($productId);

        return $this->assets->storeUpload($file) + ['label' => (string) __('ai::ad_studio.studio.images.uploaded')];
    }

    /**
     * Free voice sample: one short sentence per voice + language, generated once and cached
     * on the store's public disk.
     *
     * @throws AiRequestException|DomainException
     */
    public function sample(string $voice, string $locale): string
    {
        if (($reason = $this->voices->unavailableReason()) !== null) {
            throw new DomainException($reason);
        }

        if (! $this->voices->hasVoice($voice)) {
            throw new DomainException((string) __('ai::ad_studio.studio.errors.voice'));
        }

        $disk = Storage::disk('public');
        $path = 'ai-ads/samples/'.sha1($this->voices->label().'|'.$voice.'|'.$locale).'.mp3';

        if (! $disk->exists($path)) {
            $text = (string) __('ai::ad_studio.studio.voice.sample_text', [], str_starts_with($locale, 'ar') ? 'ar' : 'en');
            $disk->put($path, $this->voices->speak(new VoiceOverRequest($text, $voice, $locale, $this->languages->storeLanguages()[$locale] ?? $locale)));
        }

        return AdStudioAssets::publicUrl($path);
    }

    private function imageModel(): string
    {
        try {
            return app(AiClientFactory::class)->config(AiAction::AdImages)->model;
        } catch (Throwable) {
            return 'gpt-image-1';
        }
    }
}
