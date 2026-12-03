<?php

namespace App\Modules\Ai\Services\VideoAds;

use App\Modules\Ai\DTOs\AiQuotaStatus;
use App\Modules\Ai\DTOs\StudioAdData;
use App\Modules\Ai\Enums\VideoAdAspect;
use App\Modules\Ai\Enums\VideoAdFormat;
use App\Modules\Ai\Enums\VideoAdOutput;
use App\Modules\Ai\Enums\VideoAdPlacement;
use App\Modules\Ai\Enums\VideoAdPlatform;
use App\Modules\Ai\Enums\VideoAdPresenter;
use App\Modules\Ai\Enums\VideoAdStatus;
use App\Modules\Ai\Enums\VideoAdTone;
use App\Modules\Ai\Enums\VideoAdType;
use App\Modules\Ai\Enums\VideoAdVoice;
use App\Modules\Ai\Events\VideoAdUpdated;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Jobs\GenerateVideoAd;
use App\Modules\Ai\Models\VideoAd;
use App\Modules\Ai\Repositories\Contracts\VideoAdRepositoryContract;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use App\Modules\Ai\Services\Quota\AiQuotaService;
use App\Modules\Ai\Services\VideoAds\Music\AdMusicLibrary;
use App\Modules\Ai\Services\VideoAds\Voice\VoiceOption;
use App\Modules\Ai\Services\VideoAds\Voice\VoiceOverEngine;
use App\Modules\Ai\Support\AiActions;
use App\Modules\Ai\Support\VideoAdLive;
use App\Modules\Billing\Enums\PlanLimit;
use App\Modules\Catalog\DTOs\Vendor\StoreProductView;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Services\StoreCountries;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Shared\Services\BaseService;
use DomainException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Throwable;
use ZipArchive;

/**
 * AI Advertising Studio (VEN-010c / VEN-009e): queues video ads for the store's products
 * (quota first: this month's `ai_ads` usage + ads still being generated), lists, retries
 * and deletes them, and shapes everything the wizard, the Advertising Library and the
 * dashboard widget show. Generation itself: VideoAdGenerator (queued GenerateVideoAd).
 */
class VideoAdStudioService extends BaseService
{
    /** Lengths of the legacy wizard options (library filters); the studio offers StudioAdRequest::DURATIONS. */
    public const DURATIONS = [15, 30, 60];

    public function __construct(
        private readonly VideoAdRepositoryContract $ads,
        private readonly StoreProductRepositoryContract $products,
        private readonly StoreCatalogReader $reader,
        private readonly AiQuotaService $quota,
        private readonly ProductAiTranslationService $languages,
        private readonly StoreCountries $countries,
        private readonly VideoAdRenderer $renderer,
        private readonly VoiceOverEngine $voices,
        private readonly AdMusicLibrary $music,
    ) {}

    public function quota(int $tenantId): AiQuotaStatus
    {
        return $this->quota->status(PlanLimit::AiAds, $tenantId);
    }

    /**
     * Ad Studio "Generate ad": stores the six steps on a new ad (a new version when it
     * re-renders an ad) and queues it. Quota first: this month's `ai_ads` usage + ads
     * still being generated.
     *
     * @throws AiQuotaExceededException|DomainException
     */
    public function createFromStudio(StudioAdData $data, ?int $staffId, int $tenantId): VideoAd
    {
        $this->ensureQuota($tenantId);
        $product = $this->product($data->productId);
        $parent = $data->parentId !== null ? $this->ads->find($data->parentId) : null;
        $root = $parent instanceof VideoAd ? $parent->rootId() : null;
        $placement = VideoAdPlacement::tryFrom($data->placements[0] ?? '') ?? VideoAdPlacement::Instagram;
        $voice = $data->voiceId !== null ? collect($this->voices->voices())->first(static fn (VoiceOption $option): bool => $option->id === $data->voiceId) : null;
        $scenes = $data->scenes;

        /** @var VideoAd $ad */
        $ad = $this->ads->create([
            'parent_id' => $root,
            'version' => $root !== null ? $this->ads->nextVersion($root) : 1,
            'store_product_id' => $product->id,
            'product_name' => mb_substr($this->reader->view($product)->name, 0, 255),
            'created_by' => $staffId,
            'format' => $data->format,
            'goal' => $data->goal,
            'placements' => $data->placements,
            'video_type' => VideoAdType::AdStyle,
            'presenter' => VideoAdPresenter::None,
            'voice' => $voice?->gender ?? VideoAdVoice::None,
            'voice_id' => $voice?->id,
            'voice_locale' => $data->voiceLocale,
            'voice_speed' => $data->voiceSpeed,
            'tone' => VideoAdTone::Friendly,
            'locale' => $data->locale,
            'platform' => $placement->platform($data->aspect),
            'aspect' => $data->aspect,
            'duration' => $data->duration,
            'scenes' => $scenes,
            'script_edited' => $data->scriptEdited,
            'headline' => $data->headline ?? mb_substr((string) ($scenes[0]['text'] ?: $scenes[0]['voice']), 0, 255),
            'hook' => mb_substr((string) ($scenes[0]['text'] ?? ''), 0, 500),
            'voiceover' => VideoAdGenerator::voiceText($scenes),
            'caption' => $data->caption,
            'hashtags' => $data->hashtags,
            'images' => $data->images,
            'music_track' => $data->musicTrack,
            'music_volume' => $data->musicVolume,
            'status' => VideoAdStatus::Queued,
            'progress' => 0,
        ]);

        $this->queue($ad, $tenantId);

        return $ad;
    }

    /**
     * "Also export" another video size of a ready ad: a free copy rendered from the same
     * script, images, voice and music (listed in the source's `exports`).
     *
     * @throws DomainException
     */
    public function exportSize(VideoAd $ad, VideoAdAspect $aspect, int $tenantId): VideoAd
    {
        if (! $ad->isReady() || $ad->format !== VideoAdFormat::Video || $ad->images === null) {
            throw new DomainException((string) __('ai::ad_studio.errors.not_ready'));
        }

        $existing = isset($ad->exports[$aspect->value]) ? $this->ads->find((int) $ad->exports[$aspect->value]) : null;

        if ($existing instanceof VideoAd && $existing->status !== VideoAdStatus::Failed) {
            return $existing;
        }

        $attributes = $ad->only(['store_product_id', 'product_name', 'format', 'goal', 'placements', 'video_type', 'presenter', 'voice', 'voice_id', 'voice_locale', 'voice_speed', 'tone', 'locale', 'platform', 'duration', 'scenes', 'script_edited', 'headline', 'hook', 'voiceover', 'caption', 'hashtags', 'images', 'music_track', 'music_volume']);

        /** @var VideoAd $copy */
        $copy = $this->ads->create($attributes + [
            'parent_id' => $ad->id,
            'version' => $ad->version,
            'created_by' => $ad->created_by,
            'aspect' => $aspect,
            'status' => VideoAdStatus::Queued,
            'progress' => 0,
        ]);
        $this->ads->update($ad, ['exports' => array_merge($ad->exports ?? [], [$aspect->value => $copy->id])]);
        $this->queue($copy, $tenantId);

        return $copy;
    }

    /** "Cancel render": the job stops at its next stage; no credit is used. */
    public function cancel(VideoAd $ad): void
    {
        if (! $ad->status->isActive()) {
            throw new DomainException((string) __('ai::ad_studio.studio.errors.not_running'));
        }

        $this->ads->update($ad, ['status' => VideoAdStatus::Failed, 'error' => (string) __('ai::ad_studio.studio.progress.cancelled'), 'finished_at' => now()]);

        try {
            VideoAdUpdated::dispatch((int) tenant()?->getTenantKey(), $ad);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Captions of a ready video as SubRip (.srt), timed per scene.
     */
    public function srt(VideoAd $ad): string
    {
        $lines = [];

        foreach (VideoAdGenerator::timedCaptions($ad->scenes ?? [], $ad->duration) as $index => $caption) {
            $text = trim((string) ($ad->scenes[$index]['voice'] ?? '')) ?: $caption['text'];

            if ($text === '') {
                continue;
            }

            $lines[] = (count($lines) + 1)."\n".self::srtTime($caption['start']).' --> '.self::srtTime($caption['end'])."\n".$text."\n";
        }

        return implode("\n", $lines);
    }

    /**
     * "My ads" grid (newest first): the product's ads, or the store's without a product.
     *
     * @return list<array<string, mixed>>
     */
    public function history(?int $productId, bool $canManage, int $limit = 24): array
    {
        return $this->ads->history($productId, $limit)->map(fn (VideoAd $ad): array => $this->present($ad, $canManage))->values()->all();
    }

    public function historyCount(?int $productId): int
    {
        return $this->ads->historyCount($productId);
    }

    public function activeFor(int $productId): ?VideoAd
    {
        return $this->ads->activeFor($productId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function presentById(int $id, bool $canManage): ?array
    {
        $ad = $this->ads->find($id);

        return $ad instanceof VideoAd ? $this->present($ad, $canManage) : null;
    }

    private static function srtTime(float $seconds): string
    {
        $millis = (int) round($seconds * 1000);

        return sprintf('%02d:%02d:%02d,%03d', intdiv($millis, 3600000), intdiv($millis, 60000) % 60, intdiv($millis, 1000) % 60, $millis % 1000);
    }

    /**
     * Run a failed ad again with the same choices.
     *
     * @throws AiQuotaExceededException|DomainException
     */
    public function retry(VideoAd $ad, int $tenantId): VideoAd
    {
        if ($ad->status !== VideoAdStatus::Failed) {
            throw new DomainException((string) __('ai::ad_studio.errors.not_failed'));
        }

        if ($ad->store_product_id === null || $this->products->find($ad->store_product_id) === null) {
            throw new DomainException((string) __('ai::ad_studio.errors.product_missing'));
        }

        // An ad without its own script / images needs the providers that write them (decision #187).
        if ((($ad->scenes ?? []) === [] || ! isset($ad->scenes[0]['text'])) && ! AiActions::available(...AiActions::videoAd())) {
            throw new DomainException((string) AiActions::reason(...AiActions::videoAd()));
        }

        $this->ensureQuota($tenantId);
        $this->ads->update($ad, ['status' => VideoAdStatus::Queued, 'progress' => 0, 'error' => null, 'started_at' => null, 'finished_at' => null]);
        $this->queue($ad, $tenantId);

        return $ad;
    }

    public function delete(VideoAd $ad): void
    {
        Storage::disk('public')->deleteDirectory($ad->directory());
        $this->ads->delete($ad);
    }

    public function find(int $id): VideoAd
    {
        /** @var VideoAd */
        return $this->ads->findOrFail($id);
    }

    /**
     * Select2 page of the store's products with their image (studio product picker).
     *
     * @return array{results: list<array{id: int, text: string, image: string|null}>, pagination: array{more: bool}}
     */
    public function searchProducts(?string $term, int $page): array
    {
        $query = $this->products->query()->orderBy('sort_order')->orderBy('id');

        if ($term !== null && trim($term) !== '') {
            $this->products->whereMatches($query, trim($term));
        }

        $results = $this->reader->withRelations($query)->paginate(12, ['*'], 'page', max(1, $page));

        return [
            'results' => array_map(static fn (StoreProductView $view): array => ['id' => $view->id(), 'text' => $view->name, 'image' => $view->primaryImageUrl()], $this->reader->views($results->getCollection())),
            'pagination' => ['more' => $results->hasMorePages()],
        ];
    }

    /**
     * @return array{id: int, name: string, image: string|null}|null
     */
    public function productCard(?int $id): ?array
    {
        $product = $id !== null ? $this->products->find($id) : null;

        if (! $product instanceof StoreProduct) {
            return null;
        }

        $view = $this->reader->view($product);

        return ['id' => $product->id, 'name' => $view->name, 'image' => $view->primaryImageUrl()];
    }

    /**
     * Everything the wizard needs (JSON island of the studio modal).
     *
     * @return array<string, mixed>
     */
    public function studio(int $tenantId): array
    {
        $languages = $this->languages->storeLanguages();

        return [
            'platforms' => array_map(static fn (VideoAdPlatform $platform): array => [
                'value' => $platform->value,
                'aspects' => array_map(static fn (VideoAdAspect $aspect): string => $aspect->value, $platform->aspects()),
            ], VideoAdPlatform::cases()),
            'locale' => array_key_exists(app()->getLocale(), $languages) ? app()->getLocale() : (array_key_first($languages) ?? app()->getLocale()),
            'quota' => $this->quota($tenantId)->toClient(),
            'live' => VideoAdLive::config($tenantId),
            'renderer' => $this->renderer->available() ? VideoAdOutput::Video->value : VideoAdOutput::Slideshow->value,
            'urls' => [
                'store' => vendor_route('marketing.ads.store'),
                'products' => vendor_route('marketing.ads.products'),
                'show' => vendor_route('marketing.ads.show', ['ad' => '__ID__']),
                'library' => vendor_route('marketing.ads.index'),
            ],
        ];
    }

    /**
     * @return array{types: array<string, string>, presenters: array<string, string>, voices: array<string, string>, tones: array<string, string>, platforms: array<string, string>, aspects: array<string, string>, durations: array<int, string>, languages: array<string, string>, countries: array<int, string>}
     */
    public function options(): array
    {
        return [
            'types' => VideoAdType::options(),
            'presenters' => VideoAdPresenter::options(),
            'voices' => VideoAdVoice::options(),
            'tones' => VideoAdTone::options(),
            'platforms' => VideoAdPlatform::options(),
            'aspects' => VideoAdAspect::options(),
            'durations' => array_combine(self::DURATIONS, array_map(static fn (int $seconds): string => (string) __('ai::ad_studio.seconds', ['count' => $seconds]), self::DURATIONS)),
            'languages' => $this->languages->storeLanguages(),
            'countries' => $this->countries->available()->mapWithKeys(static fn (Country $country): array => [(int) $country->id => (string) $country->name])->all(),
        ];
    }

    /**
     * Client payload of one ad (status polling, result screen, library preview).
     *
     * @return array<string, mixed>
     */
    public function present(VideoAd $ad, bool $canManage): array
    {
        $disk = Storage::disk('public');
        $url = static fn (?string $path): ?string => $path !== null && $path !== '' ? AdStudioAssets::publicUrl($path) : null;
        $country = $ad->country_id !== null ? $this->countries->find($ad->country_id) : null;
        $hashtags = $ad->hashtags ?? [];
        $text = trim((string) $ad->caption.($hashtags !== [] ? "\n\n".implode(' ', $hashtags) : ''));
        $videoUrl = $url($ad->video_path);

        return [
            'id' => $ad->id,
            'status' => $ad->status->value,
            'status_label' => $ad->status->label(),
            'status_tone' => $ad->status->tone(),
            'active' => $ad->status->isActive(),
            'progress' => $ad->progress,
            'product' => $ad->product_name,
            'product_id' => $ad->store_product_id,
            'type' => $ad->video_type->label(),
            'presenter' => $ad->presenter->label(),
            'voice' => $ad->voice->label(),
            'tone' => $ad->tone->label(),
            'language' => $this->languages->storeLanguages()[$ad->locale] ?? strtoupper($ad->locale),
            'platform' => $ad->platform->label(),
            'platform_icon' => $ad->platform->icon(),
            'aspect' => $ad->aspect->value,
            'aspect_class' => $ad->aspect->cssClass(),
            'duration' => $ad->duration,
            'duration_label' => (string) __('ai::ad_studio.seconds_short', ['count' => $ad->duration]),
            'country' => $country !== null ? ['name' => (string) $country->name, 'flag' => (string) $country->flag] : null,
            'headline' => $ad->headline,
            'hook' => $ad->hook,
            'captions' => array_values(array_map(static fn (array $scene): string => (string) ($scene['caption'] ?? ''), $ad->scenes ?? [])),
            'caption' => $ad->caption,
            'hashtags' => $hashtags,
            'text' => $text,
            'output' => $ad->output?->value,
            'video_url' => $videoUrl,
            'poster_url' => $url($ad->poster_path),
            'audio_url' => $url($ad->audio_path),
            'frames' => array_values(array_filter(array_map($url, $ad->frames ?? []))),
            'error' => $ad->error,
            'created_at' => $ad->created_at->translatedFormat('j M Y, H:i'),
            'share_text' => trim((string) $ad->headline.' '.($videoUrl ?? '')),
            'share_url' => $videoUrl ?? $url($ad->poster_path),
            'version' => $ad->version,
            'parent_id' => $ad->parent_id,
            'root_id' => $ad->rootId(),
            'is_export' => $ad->parent_id !== null && $this->isExport($ad),
            'format' => $ad->format->value,
            'format_label' => $this->formatLabel($ad),
            'dimensions' => implode('×', $ad->aspect->dimensions()),
            'size' => $this->fileSize($ad),
            'finished_ago' => $ad->finished_at?->diffForHumans(),
            'goal' => $ad->goal?->value,
            'placements' => $ad->placements ?? [],
            'scenes' => array_values(array_map(static fn (array $scene): array => ['role' => (string) ($scene['role'] ?? ''), 'voice' => (string) ($scene['voice'] ?? ''), 'text' => (string) ($scene['text'] ?? $scene['caption'] ?? '')], $ad->scenes ?? [])),
            'script_edited' => $ad->script_edited,
            'locale' => $ad->locale,
            'voice_id' => $ad->voice_id,
            'voice_name' => $ad->voice_id !== null ? ucfirst($ad->voice_id) : null,
            'voice_locale' => $ad->voice_locale,
            'voice_speed' => number_format((float) $ad->voice_speed, 1, '.', ''),
            'images' => array_values(array_map(static fn (mixed $ref): array => ['ref' => (string) $ref, 'url' => str_starts_with((string) $ref, 'draft:') ? AdStudioAssets::publicUrl(AdStudioAssets::DRAFTS.'/'.substr((string) $ref, 6)) : null], $ad->images ?? [])),
            'music_track' => $ad->music_track,
            'music_title' => $ad->music_track !== null ? $this->music->title($ad->music_track) : null,
            'music_volume' => $ad->music_volume,
            'exports' => $ad->exports ?? [],
            'refunded' => $ad->status === VideoAdStatus::Failed,
            'stamp' => $ad->created_at->isToday() ? (string) __('ai::ad_studio.studio.history.today', ['time' => $ad->created_at->format('H:i')]) : $ad->created_at->translatedFormat('j M'),
            'urls' => [
                'show' => vendor_route('marketing.ads.show', ['ad' => $ad->id]),
                'download' => $ad->isReady() ? vendor_route('marketing.ads.download', ['ad' => $ad->id]) : null,
                'retry' => $canManage && $ad->status === VideoAdStatus::Failed ? vendor_route('marketing.ads.retry', ['ad' => $ad->id]) : null,
                'destroy' => $canManage && ! $ad->status->isActive() ? vendor_route('marketing.ads.destroy', ['ad' => $ad->id]) : null,
                'store' => $ad->store_product_id !== null && tenant() !== null ? StoreSettingsService::storeUrl(tenant()).'/products/'.$ad->store_product_id : null,
                'cancel' => $canManage && $ad->status->isActive() ? vendor_route('marketing.ads.cancel', ['ad' => $ad->id]) : null,
                'srt' => $ad->isReady() && $ad->format === VideoAdFormat::Video ? vendor_route('marketing.ads.export', ['ad' => $ad->id, 'kind' => 'srt']) : null,
                'cover' => $ad->isReady() && $ad->poster_path !== null ? vendor_route('marketing.ads.export', ['ad' => $ad->id, 'kind' => 'cover']) : null,
                'export' => $canManage && $ad->isReady() && $ad->format === VideoAdFormat::Video ? vendor_route('marketing.ads.export-size', ['ad' => $ad->id]) : null,
                'versions' => vendor_route('marketing.ads.versions', ['ad' => $ad->id]),
            ],
        ];
    }

    /**
     * Version list of an ad's chain ("Versions" on the result, design 345:12658).
     *
     * @return list<array{id: int, version: int, label: string, stamp: string, status: string, export: bool}>
     */
    public function versions(VideoAd $ad): array
    {
        return $this->ads->versions($ad->rootId())
            ->reject(fn (VideoAd $item): bool => $this->isExport($item))
            ->map(fn (VideoAd $item): array => [
                'id' => $item->id,
                'version' => $item->version,
                'label' => implode(' · ', array_filter([
                    $item->created_at->isToday() ? (string) __('ai::ad_studio.studio.history.today', ['time' => $item->created_at->format('H:i')]) : $item->created_at->translatedFormat('j M H:i'),
                    $item->voice_id !== null ? ucfirst($item->voice_id) : (string) __('ai::ad_studio.studio.voice.none'),
                    $item->music_track !== null ? $this->music->title($item->music_track) : null,
                ])),
                'stamp' => $item->created_at->translatedFormat('j M Y, H:i'),
                'status' => $item->status->value,
                'export' => false,
            ])->values()->all();
    }

    private function isExport(VideoAd $ad): bool
    {
        if ($ad->parent_id === null) {
            return false;
        }

        $source = $this->ads->find($ad->parent_id);

        return $source instanceof VideoAd && in_array($ad->id, array_map('intval', $source->exports ?? []), true);
    }

    private function formatLabel(VideoAd $ad): string
    {
        return $ad->format === VideoAdFormat::Image
            ? (string) __('ai::ad_studio.studio.formats.image_set')
            : (string) __('ai::ad_studio.studio.formats.video_label', ['aspect' => $ad->aspect->value, 'seconds' => $ad->duration]);
    }

    private function fileSize(VideoAd $ad): ?string
    {
        $disk = Storage::disk('public');

        if ($ad->video_path === null || ! $disk->exists($ad->video_path)) {
            return null;
        }

        return Number::fileSize($disk->size($ad->video_path), 1);
    }

    /**
     * Newest ready ads for the dashboard widget (VEN-009e).
     *
     * @return list<array<string, mixed>>
     */
    public function latest(int $limit, bool $canManage): array
    {
        return $this->ads->latestReady($limit)->map(fn (VideoAd $ad): array => $this->present($ad, $canManage))->values()->all();
    }

    public function activeCount(): int
    {
        return $this->ads->activeCount();
    }

    /**
     * Downloadable file of a ready ad: the MP4, or a ZIP of the slideshow (scenes, voice-over, captions).
     *
     * @return array{path: string, name: string, temporary: bool}
     */
    public function download(VideoAd $ad): array
    {
        if (! $ad->isReady()) {
            throw new DomainException((string) __('ai::ad_studio.errors.not_ready'));
        }

        $disk = Storage::disk('public');
        $base = 'ad-'.$ad->id;

        if ($ad->output === VideoAdOutput::Video && $ad->video_path !== null && $disk->exists($ad->video_path)) {
            return ['path' => $disk->path($ad->video_path), 'name' => $base.'.mp4', 'temporary' => false];
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'ad-zip');
        $zip = new ZipArchive;

        if ($zipPath === false || $zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
            throw new DomainException((string) __('ai::ad_studio.errors.generic'));
        }

        foreach (array_values($ad->frames ?? []) as $index => $frame) {
            if ($disk->exists($frame)) {
                $zip->addFile($disk->path($frame), sprintf('scene-%d.%s', $index + 1, pathinfo($frame, PATHINFO_EXTENSION)));
            }
        }

        if ($ad->audio_path !== null && $disk->exists($ad->audio_path)) {
            $zip->addFile($disk->path($ad->audio_path), 'voice-over.mp3');
        }

        $captions = array_map(static fn (array $scene): string => (string) ($scene['caption'] ?? ''), $ad->scenes ?? []);
        $zip->addFromString('script.txt', implode("\n\n", array_filter([(string) $ad->headline, implode("\n", $captions), (string) $ad->voiceover, (string) $ad->caption, implode(' ', $ad->hashtags ?? [])])));
        $zip->close();

        return ['path' => $zipPath, 'name' => $base.'.zip', 'temporary' => true];
    }

    /**
     * @throws AiQuotaExceededException
     */
    private function ensureQuota(int $tenantId): void
    {
        $status = $this->quota($tenantId);

        if ($status->max !== null && $status->used + $this->ads->activeCount() >= $status->max) {
            throw new AiQuotaExceededException($status);
        }
    }

    private function product(int $id): StoreProduct
    {
        $product = $this->products->find($id);

        if (! $product instanceof StoreProduct) {
            throw new DomainException((string) __('ai::ad_studio.errors.product_missing'));
        }

        return $product;
    }

    private function queue(VideoAd $ad, int $tenantId): void
    {
        GenerateVideoAd::dispatch($ad->id)->afterCommit();

        try {
            VideoAdUpdated::dispatch($tenantId, $ad);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
