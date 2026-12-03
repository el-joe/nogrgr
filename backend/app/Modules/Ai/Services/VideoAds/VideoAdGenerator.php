<?php

namespace App\Modules\Ai\Services\VideoAds;

use App\Modules\Ai\DTOs\AiUsageContext;
use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Enums\AiFeature;
use App\Modules\Ai\Enums\VideoAdFormat;
use App\Modules\Ai\Enums\VideoAdOutput;
use App\Modules\Ai\Enums\VideoAdSceneRole;
use App\Modules\Ai\Enums\VideoAdStatus;
use App\Modules\Ai\Events\VideoAdUpdated;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Models\VideoAd;
use App\Modules\Ai\Notifications\VideoAdNotification;
use App\Modules\Ai\Repositories\Contracts\VideoAdRepositoryContract;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use App\Modules\Ai\Services\Providers\AiActionRunner;
use App\Modules\Ai\Services\Providers\AiSession;
use App\Modules\Ai\Services\VideoAds\Music\AdMusicLibrary;
use App\Modules\Ai\Services\VideoAds\Voice\VoiceOverEngine;
use App\Modules\Ai\Services\VideoAds\Voice\VoiceOverRequest;
use App\Modules\Catalog\DTOs\Vendor\StoreProductView;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Identity\Repositories\Contracts\VendorStaffRepositoryContract;
use App\Shared\Services\BaseService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Generates one Ad Studio ad (queued GenerateVideoAd, tenant context, `redis-long`).
 * Stages as the generating screen shows them (design 345:12550):
 *   1. script — the vendor's edited scenes; only an ad without scenes asks the `ad_script`
 *      provider (chat, JSON) for them;
 *   2. voice-over — VoiceOverEngine (OpenAI speech today), skipped for "No voice-over";
 *   3. images — the vendor's ordered picks (gallery / uploads / AI scenes); only an ad
 *      without picks asks `ad_images` for scenes;
 *   4. video render + 5. music mix & export — ffmpeg (VideoAdRenderer::renderStudio), or
 *      the still banners of an image ad; no ffmpeg → animated slideshow.
 * Everything runs inside ONE AiActionRunner::run (= one `video_ad` usage row = one video
 * credit, written only when the whole ad succeeded — a failed or cancelled ad costs
 * nothing: "refunded automatically"). An export of a ready ad in another size reuses its
 * script, images and voice and is free.
 */
class VideoAdGenerator extends BaseService
{
    public function __construct(
        private readonly AiActionRunner $runner,
        private readonly VideoAdRepositoryContract $ads,
        private readonly StoreProductRepositoryContract $products,
        private readonly StoreCatalogReader $reader,
        private readonly VideoAdRenderer $renderer,
        private readonly ProductAiTranslationService $languages,
        private readonly VendorStaffRepositoryContract $staff,
        private readonly AdStudioAssets $assets,
        private readonly AdMusicLibrary $music,
        private readonly VoiceOverEngine $voices,
        private readonly AdScriptWriter $writer,
    ) {}

    /** Legacy 4-step wizard: scenes per length (kept for ads made before the Ad Studio). */
    public static function sceneCount(int $duration): int
    {
        return $duration >= 30 ? 6 : 4;
    }

    public function generate(int $adId): void
    {
        $ad = $this->ads->find($adId);

        if (! $ad instanceof VideoAd || ! $ad->status->isActive()) {
            return;
        }

        $product = $ad->store_product_id !== null ? $this->products->find($ad->store_product_id) : null;

        if (! $product instanceof StoreProduct) {
            $this->fail($ad, (string) __('ai::ad_studio.errors.product_missing'));

            return;
        }

        $tenantId = (int) tenant()?->getTenantKey();
        $disk = Storage::disk('public');
        $disk->deleteDirectory($ad->directory());
        $disk->makeDirectory($ad->directory());

        try {
            $this->advance($ad, VideoAdStatus::Scripting, 5, ['started_at' => now(), 'error' => null]);
            $view = $this->reader->view($product);

            if ($this->isFreeExport($ad)) {
                $this->produce(null, $ad, $product, $view, $disk);
            } else {
                $this->runner->run(
                    AiAction::AdScript,
                    new AiUsageContext(AiFeature::VideoAd, $tenantId, 'video_ad:'.$ad->id),
                    fn (AiSession $session) => $this->produce($session, $ad, $product, $view, $disk),
                    timeout: 180,
                );
            }

            $this->notify($ad, 'ready');
        } catch (VideoAdCancelled) {
            $disk->deleteDirectory($ad->directory());
        } catch (AiQuotaExceededException $exception) {
            $this->fail($ad, $exception->getMessage());
        } catch (AiRequestException $exception) {
            $this->fail($ad, (string) __('ai::ad_studio.errors.provider'));
            report($exception);
        } catch (Throwable $exception) {
            $this->fail($ad, (string) __('ai::ad_studio.errors.generic'));
            report($exception);
        }
    }

    private function produce(?AiSession $session, VideoAd $ad, StoreProduct $product, StoreProductView $view, Filesystem $disk): void
    {
        $this->script($session, $ad, $view);
        $this->advance($ad, VideoAdStatus::Voice, 15);
        $audio = $this->voiceOver($ad, $disk);
        $this->advance($ad, VideoAdStatus::Visuals, 30, ['audio_path' => $audio]);
        $images = $this->images($session, $ad, $product, $view, $disk);
        $this->advance($ad, VideoAdStatus::Rendering, 60, ['frames' => $images]);

        $ad->format === VideoAdFormat::Image
            ? $this->banners($ad, $images, $disk)
            : $this->video($ad, $images, $audio, $disk);
    }

    /** Stage 1: keep the vendor's script; write one only when the ad has none. */
    private function script(?AiSession $session, VideoAd $ad, StoreProductView $view): void
    {
        if (($ad->scenes ?? []) !== [] && isset($ad->scenes[0]['text'])) {
            return;
        }

        if ($session === null) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Export without script.');
        }

        $script = $this->writer->write($session->client(AiAction::AdScript), $ad->format, $ad->duration, $ad->locale, $ad->goal, $ad->placements ?? [], $view, $ad->notes);
        $this->ads->update($ad, [
            'scenes' => $script['scenes'],
            'headline' => $script['headline'],
            'hook' => $script['scenes'][0]['text'] ?? $script['headline'],
            'voiceover' => self::voiceText($script['scenes']),
            'caption' => $script['caption'],
            'hashtags' => $script['hashtags'],
        ]);
    }

    /** Stage 2: voice-over (engine), reused from the source ad for a size export. */
    private function voiceOver(VideoAd $ad, Filesystem $disk): ?string
    {
        $text = self::voiceText($ad->scenes ?? []);

        // Ads of the legacy wizard only stored a gender: its OpenAI voice (marin / cedar).
        $voiceId = $ad->voice_id ?? $ad->voice->openAiVoice();

        if ($voiceId === null || $text === '' || $ad->format === VideoAdFormat::Image || ! $this->voices->hasVoice($voiceId)) {
            return null;
        }

        $source = $ad->parent_id !== null ? $this->ads->find($ad->parent_id) : null;
        $path = $ad->directory().'/voice.mp3';

        if ($source instanceof VideoAd && $this->isFreeExport($ad) && $source->audio_path !== null && $disk->exists($source->audio_path)) {
            $disk->copy($source->audio_path, $path);

            return $path;
        }

        if ($this->voices->unavailableReason() !== null) {
            return null;
        }

        $locale = $ad->voice_locale ?? $ad->locale;
        $disk->put($path, $this->voices->speak(new VoiceOverRequest(
            text: $text,
            voice: $voiceId,
            locale: $locale,
            language: $this->languageName($locale),
            speed: (float) $ad->voice_speed,
            direction: $ad->goal?->prompt(),
        )));

        return $path;
    }

    /**
     * Stage 3: the vendor's picks in order; AI scenes only when nothing was picked.
     *
     * @return list<string> paths on the public disk
     */
    private function images(?AiSession $session, VideoAd $ad, StoreProduct $product, StoreProductView $view, Filesystem $disk): array
    {
        $paths = [];

        foreach (array_values($ad->images ?? []) as $index => $ref) {
            $image = $this->assets->read($product, (string) $ref);

            if ($image === null) {
                continue;
            }

            $path = $ad->directory().'/scene-'.($index + 1).'.'.$image['extension'];
            $disk->put($path, $image['binary']);
            $paths[] = $path;
        }

        if ($paths !== []) {
            return $paths;
        }

        $reference = $this->assets->read($product, 'gallery:0');

        if ($session === null) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Export without images.');
        }

        $scenes = $ad->scenes ?? [];
        $count = max(1, min(4, count($scenes)));

        for ($index = 0; $index < $count; $index++) {
            $prompt = AdScriptWriter::scenePrompt($view->name, (string) ($scenes[$index]['visual'] ?? $scenes[$index]['text'] ?? ''), $ad->aspect, $reference !== null);
            $binary = $session->images(AiAction::AdImages, $prompt, $ad->aspect->imageSize(), 1, $reference)[0];
            $path = $ad->directory().'/scene-'.($index + 1).'.png';
            $disk->put($path, $binary);
            $paths[] = $path;
            $this->advance($ad, VideoAdStatus::Visuals, 30 + (int) round(30 * ($index + 1) / $count));
        }

        return $paths;
    }

    /**
     * Stages 4 + 5: render the MP4 with the music mixed under the voice (slideshow without ffmpeg).
     *
     * @param  list<string>  $images
     */
    private function video(VideoAd $ad, array $images, ?string $audio, Filesystem $disk): void
    {
        if ($images === []) {
            throw new RuntimeException('No scene images.');
        }

        if (! $this->renderer->available()) {
            $this->finish($ad, ['output' => VideoAdOutput::Slideshow, 'poster_path' => $images[0], 'video_path' => null]);

            return;
        }

        $video = $ad->directory().'/ad.mp4';
        $poster = $ad->directory().'/poster.jpg';
        $music = $ad->music_track !== null && $this->music->exists($ad->music_track) ? ['path' => $this->music->path($ad->music_track), 'volume' => $ad->music_volume] : null;
        $this->advance($ad, VideoAdStatus::Rendering, 65);

        $this->renderer->renderStudio(
            array_map(static fn (string $path): string => $disk->path($path), $images),
            self::timedCaptions($ad->scenes ?? [], $ad->duration),
            $audio !== null ? $disk->path($audio) : null,
            $music,
            $ad->aspect,
            $ad->duration,
            $disk->path($ad->directory()),
            $disk->path($video),
            $disk->path($poster),
            $this->isRtl($ad->locale),
        );
        $disk->delete($ad->directory().'/captions.ass');
        $this->advance($ad, VideoAdStatus::Rendering, 95);
        $this->finish($ad, ['output' => VideoAdOutput::Video, 'video_path' => $video, 'poster_path' => $poster]);
    }

    /**
     * Image ad: one banner per size of the set (1:1, 4:5, 9:16), headline + call to action.
     *
     * @param  list<string>  $images
     */
    private function banners(VideoAd $ad, array $images, Filesystem $disk): void
    {
        if ($images === []) {
            throw new RuntimeException('No scene images.');
        }

        if (! $this->renderer->available()) {
            $this->finish($ad, ['output' => VideoAdOutput::Images, 'poster_path' => $images[0], 'frames' => $images, 'video_path' => null]);

            return;
        }

        $scenes = $ad->scenes ?? [];
        $headline = (string) ($scenes[0]['text'] ?? $ad->headline ?? '');
        $cta = (string) ($scenes[count($scenes) - 1]['text'] ?? $ad->goal?->cta() ?? '');
        $banners = [];

        foreach (VideoAdFormat::imageSet() as $index => $aspect) {
            $path = $ad->directory().'/banner-'.str_replace(':', 'x', $aspect->value).'.jpg';
            $this->renderer->renderBanner($disk->path($images[$index % count($images)]), $headline, $cta, $aspect, $disk->path($ad->directory()), $disk->path($path), $this->isRtl($ad->locale));
            $banners[] = $path;
            $this->advance($ad, VideoAdStatus::Rendering, 60 + 12 * ($index + 1));
        }

        $this->finish($ad, ['output' => VideoAdOutput::Images, 'poster_path' => $banners[0], 'frames' => $banners, 'video_path' => null]);
    }

    /**
     * On-screen text of each scene, timed by the scene plan of the length.
     *
     * @param  list<array<string, mixed>>  $scenes
     * @return list<array{start: float, end: float, text: string}>
     */
    public static function timedCaptions(array $scenes, int $duration): array
    {
        $count = max(1, count($scenes));
        $plan = VideoAdSceneRole::timings($duration);
        $captions = [];

        foreach (array_values($scenes) as $index => $scene) {
            [$start, $end] = count($plan) === $count ? $plan[$index] : [$duration / $count * $index, $duration / $count * ($index + 1)];
            $captions[] = ['start' => (float) $start, 'end' => (float) $end, 'text' => (string) ($scene['text'] ?? $scene['caption'] ?? '')];
        }

        return $captions;
    }

    /**
     * @param  list<array<string, mixed>>  $scenes
     */
    public static function voiceText(array $scenes): string
    {
        return trim(implode(' ', array_filter(array_map(static fn (array $scene): string => trim((string) ($scene['voice'] ?? '')), $scenes))));
    }

    /** An export of a ready ad in another size: listed in its source's `exports`. */
    private function isFreeExport(VideoAd $ad): bool
    {
        if ($ad->parent_id === null) {
            return false;
        }

        $source = $this->ads->find($ad->parent_id);

        return $source instanceof VideoAd && in_array($ad->id, array_map('intval', $source->exports ?? []), true);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function finish(VideoAd $ad, array $attributes): void
    {
        $this->advance($ad, VideoAdStatus::Ready, 100, $attributes + ['finished_at' => now(), 'error' => null]);
    }

    private function fail(VideoAd $ad, string $message): void
    {
        $fresh = $this->ads->find($ad->id);

        if ($fresh instanceof VideoAd && $fresh->status === VideoAdStatus::Failed) {
            return;
        }

        $this->write($ad, VideoAdStatus::Failed, $ad->progress, ['error' => mb_substr($message, 0, 500), 'finished_at' => now()]);
        $this->notify($ad, 'failed');
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws VideoAdCancelled when the vendor cancelled the render meanwhile
     */
    private function advance(VideoAd $ad, VideoAdStatus $status, int $progress, array $attributes = []): void
    {
        $fresh = $this->ads->find($ad->id);

        if (! $fresh instanceof VideoAd || $fresh->status === VideoAdStatus::Failed) {
            throw new VideoAdCancelled;
        }

        $this->write($ad, $status, $progress, $attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function write(VideoAd $ad, VideoAdStatus $status, int $progress, array $attributes = []): void
    {
        $this->ads->update($ad, $attributes + ['status' => $status, 'progress' => max(0, min(100, $progress))]);

        try {
            VideoAdUpdated::dispatch((int) tenant()?->getTenantKey(), $ad);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function notify(VideoAd $ad, string $event): void
    {
        $recipient = $ad->created_by !== null ? $this->staff->find($ad->created_by) : null;
        $recipients = $recipient instanceof VendorStaff ? collect([$recipient]) : $this->staff->activeOwners();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new VideoAdNotification($event, ['product' => $ad->product_name], vendor_route('marketing.ads.index', ['ad' => $ad->id])));
        }
    }

    private function isRtl(string $locale): bool
    {
        return in_array(explode('-', $locale)[0], ['ar', 'fa', 'he', 'ur'], true);
    }

    private function languageName(string $locale): string
    {
        return $this->languages->storeLanguages()[$locale] ?? $locale;
    }
}
