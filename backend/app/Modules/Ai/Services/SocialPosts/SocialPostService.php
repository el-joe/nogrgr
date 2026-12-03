<?php

namespace App\Modules\Ai\Services\SocialPosts;

use App\Modules\Ai\DTOs\AiUsageContext;
use App\Modules\Ai\DTOs\SocialPostRequestData;
use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Enums\AiFeature;
use App\Modules\Ai\Enums\AiRunKind;
use App\Modules\Ai\Enums\AiRunStatus;
use App\Modules\Ai\Enums\SocialPlatform;
use App\Modules\Ai\Enums\SocialTone;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Jobs\GenerateProductSocialPosts;
use App\Modules\Ai\Models\StoreProductAiRun;
use App\Modules\Ai\Models\StoreProductSocialPost;
use App\Modules\Ai\Notifications\ProductAiToolNotification;
use App\Modules\Ai\Repositories\Contracts\StoreProductSocialPostRepositoryContract;
use App\Modules\Ai\Services\Product\ProductAiRunService;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use App\Modules\Ai\Services\Providers\AiActionRunner;
use App\Modules\Ai\Services\Providers\AiClientFactory;
use App\Modules\Ai\Services\Providers\AiSession;
use App\Modules\Ai\Services\Quota\AiQuotaService;
use App\Modules\Ai\Support\ProductImageReader;
use App\Modules\Catalog\DTOs\Vendor\StoreProductView;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Identity\Repositories\Contracts\VendorStaffRepositoryContract;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Shared\Services\BaseService;
use DomainException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Generate social media posts" of a store product (decision #187, as the old project):
 * a caption + hashtags per platform and per store language, and optionally one AI image
 * (platform-agnostic, made from the product photo). Posts are SAVED per store product
 * (tenant DB) so the vendor can reopen, edit and copy them; nothing is posted anywhere.
 * One request = one queued job = one AI call of the plan's monthly quota: one text call
 * per language (captions provider) and at most one image call (image provider).
 */
class SocialPostService extends BaseService
{
    public const STALE_MINUTES = 10;

    public function __construct(
        private readonly StoreProductSocialPostRepositoryContract $posts,
        private readonly StoreProductRepositoryContract $products,
        private readonly StoreCatalogReader $reader,
        private readonly ProductAiTranslationService $languages,
        private readonly AiActionRunner $runner,
        private readonly AiClientFactory $clients,
        private readonly AiQuotaService $quota,
        private readonly VendorStaffRepositoryContract $staff,
        private readonly ProductAiRunService $runs,
    ) {}

    /**
     * Queue the posts of the chosen platforms × languages (existing ones are regenerated) as
     * one History run (decision #218). Null when every asked post is already being written.
     *
     * @throws AiQuotaExceededException|DomainException
     */
    public function request(StoreProduct $product, SocialPostRequestData $data, ?int $staffId, int $tenantId): ?StoreProductAiRun
    {
        $unavailable = $this->clients->firstUnavailable(...($data->withImage ? [AiAction::SocialCaption, AiAction::SocialImage] : [AiAction::SocialCaption]));

        if ($unavailable !== null) {
            throw new DomainException((string) $unavailable->reason);
        }

        $languages = $this->languages->storeLanguages();
        $locales = array_values(array_filter($data->locales, static fn (string $locale): bool => isset($languages[$locale])));

        if ($locales === [] || $data->platforms === []) {
            throw new DomainException((string) __('ai::tools.errors.language'));
        }

        $this->quota->ensureAvailable(AiFeature::SocialPost, $tenantId);
        $ids = [];
        $run = null;

        foreach ($locales as $locale) {
            foreach ($data->platforms as $platform) {
                $post = $this->posts->firstOrNew($product->id, $platform, $locale);

                if ($post->exists && $this->isActive($post)) {
                    continue;
                }

                $run ??= $this->runs->start($product, AiRunKind::Social, ['locales' => $locales] + $data->settings(), 0, $staffId);
                $post->fill(['run_id' => $run->id, 'status' => AiRunStatus::Queued, 'error' => null, 'image_error' => null, 'with_image' => $data->withImage, 'tone' => $data->tone->value, 'requested_by' => $staffId, 'requested_at' => now()])->save();
                $ids[] = $post->id;
            }
        }

        if ($run !== null) {
            $this->runs->syncSocial($run->id);
            GenerateProductSocialPosts::dispatch($product->id, $ids, $data->withImage, $run->id, $data->tone->value, $data->hashtags, $data->useReference);
        }

        return $run;
    }

    /**
     * The queued job.
     *
     * @param  list<int>  $postIds
     */
    public function run(int $storeProductId, array $postIds, bool $withImage, SocialTone $tone = SocialTone::Friendly, bool $hashtags = true, bool $useReference = true): void
    {
        $posts = $this->posts->query()->where('store_product_id', $storeProductId)->whereKey($postIds)->where('status', AiRunStatus::Queued->value)->get();
        $product = $this->products->query()->find($storeProductId);

        if ($posts->isEmpty()) {
            return;
        }

        if (! $product instanceof StoreProduct) {
            $posts->each(fn (StoreProductSocialPost $post) => $this->posts->update($post, ['status' => AiRunStatus::Failed, 'error' => (string) __('ai::tools.social.errors.product_missing')]));

            return;
        }

        $posts->each(fn (StoreProductSocialPost $post) => $this->posts->update($post, ['status' => AiRunStatus::Running]));
        $tenant = tenant();
        $view = $this->reader->view($this->reader->load($product));
        $link = StoreSettingsService::storeUrl($tenant).'/products/'.$product->id;
        $languages = $this->languages->storeLanguages();
        $imageError = null;

        try {
            $result = $this->runner->run(
                AiAction::SocialCaption,
                new AiUsageContext(AiFeature::SocialPost, (int) $tenant?->getTenantKey(), 'store_product:'.$product->id),
                function (AiSession $session) use ($posts, $view, $languages, $tenant, $withImage, $product, $tone, $hashtags, $useReference, &$imageError): array {
                    $captions = [];

                    foreach ($posts->groupBy('locale') as $locale => $group) {
                        $platforms = $group->map(static fn (StoreProductSocialPost $post): SocialPlatform => $post->platform)->all();
                        $captions[(string) $locale] = self::captions($session, $view, array_values($platforms), (string) $locale, $languages[$locale] ?? (string) $locale, (string) ($tenant->name ?? ''), $tone, $hashtags);
                    }

                    $image = null;

                    if ($withImage) {
                        try {
                            $image = $this->image($session, $product, $view, $useReference);
                        } catch (AiRequestException $exception) {
                            // The captions are still worth saving; the image can be asked for again.
                            report($exception);
                            $imageError = (string) __('ai::tools.social.errors.image');
                        }
                    }

                    return ['captions' => $captions, 'image' => $image];
                },
                timeout: 180,
            );
        } catch (AiQuotaExceededException $exception) {
            $this->failAll($posts, $exception->getMessage());

            return;
        } catch (AiRequestException $exception) {
            report($exception);
            $this->failAll($posts, $exception->type === AiErrorType::NotConfigured ? (string) __('ai::providers.unavailable.not_configured') : (string) __('ai::tools.social.errors.provider'));
            $this->notify($posts->first(), 'social_failed', $view->name, $product);

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->failAll($posts, (string) __('ai::tools.errors.generic'));
            $this->notify($posts->first(), 'social_failed', $view->name, $product);

            return;
        }

        foreach ($posts as $post) {
            $answer = $result['captions'][$post->locale][$post->platform->value] ?? null;

            if ($answer === null) {
                $this->posts->update($post, ['status' => AiRunStatus::Failed, 'error' => (string) __('ai::tools.social.errors.provider')]);

                continue;
            }

            $this->posts->update($post, [
                'status' => AiRunStatus::Ready,
                'caption' => $answer['caption'],
                'hashtags' => $answer['hashtags'],
                'text' => self::compose($answer['caption'], $answer['hashtags'], $link, $post->platform->maxCaption()),
                'image_path' => $result['image'] ?? $post->image_path,
                'image_error' => $imageError,
                'error' => null,
                'generated_at' => now(),
            ]);
        }

        // Only a run with an image is long enough to be worth a notification.
        if ($withImage) {
            $this->notify($posts->first(), 'social_ready', $view->name, $product);
        }
    }

    /**
     * The vendor's edited text of a saved post.
     */
    public function updateText(StoreProductSocialPost $post, string $text): StoreProductSocialPost
    {
        /** @var StoreProductSocialPost $post */
        $post = $this->posts->update($post, ['text' => $text]);

        return $post;
    }

    public function delete(StoreProductSocialPost $post): void
    {
        $path = $post->image_path;
        $this->posts->delete($post);

        if ($path !== null && ! $this->posts->query()->where('image_path', $path)->exists()) {
            Storage::disk('public')->delete($path);
        }
    }

    public function find(StoreProduct $product, int $id): StoreProductSocialPost
    {
        return $this->posts->findForProduct($product->id, $id) ?? abort(404);
    }

    /**
     * Latest saved caption of the product (the share message, decision #218): the newest
     * ready post in the locale, else in any language; null when none.
     */
    public function latestCaption(StoreProduct $product, string $locale): ?string
    {
        $query = fn () => $this->posts->query()->where('store_product_id', $product->id)->where('status', AiRunStatus::Ready->value)->whereNotNull('caption')->latest('generated_at');
        $post = $query()->where('locale', $locale)->first() ?? $query()->first();

        return $post instanceof StoreProductSocialPost ? trim((string) $post->caption) : null;
    }

    public function hasSaved(StoreProduct $product): bool
    {
        return $this->posts->query()->where('store_product_id', $product->id)->whereNotNull('generated_at')->exists();
    }

    /**
     * Saved posts of the product for the modal (also polled while a run is active).
     *
     * @return array{active: bool, posts: list<array<string, mixed>>}
     */
    public function present(StoreProduct $product): array
    {
        $languages = $this->languages->storeLanguages();
        $disk = Storage::disk('public');
        $fallback = $this->reader->view($this->reader->load($product))->primaryImageUrl();
        $prefix = $product->isOwn() ? 'catalog.own-products.' : 'catalog.products.';
        $rows = [];
        $active = false;

        foreach ($this->posts->allForProduct($product->id) as $post) {
            $running = $this->isActive($post);
            $status = $running ? $post->status : ($post->status->isActive() ? AiRunStatus::Failed : $post->status);
            $active = $active || $running;
            $rows[] = [
                'id' => $post->id,
                'platform' => $post->platform->value,
                'platform_label' => $post->platform->label(),
                'locale' => $post->locale,
                'language' => $languages[$post->locale] ?? $post->locale,
                'rtl' => in_array($post->locale, ['ar', 'he', 'fa', 'ur'], true),
                'status' => $status->value,
                'active' => $running,
                'error' => $status === AiRunStatus::Failed ? ($post->error ?: (string) __('ai::tools.social.errors.timeout')) : null,
                'has_result' => $post->hasResult(),
                'text' => (string) $post->text,
                'caption' => (string) $post->caption,
                'hashtags' => $post->hashtags ?? [],
                'run_id' => $post->run_id,
                'tone' => $post->tone,
                'max' => $post->platform->maxCaption(),
                'image' => $post->image_path !== null ? $disk->url($post->image_path) : $fallback,
                'ai_image' => $post->image_path !== null,
                'image_error' => $post->image_error,
                'age' => $post->generated_at?->diffForHumans(),
                'update_url' => vendor_route($prefix.'ai-social.update', ['product' => $product->id, 'post' => $post->id]),
                'delete_url' => vendor_route($prefix.'ai-social.destroy', ['product' => $product->id, 'post' => $post->id]),
            ];
        }

        return ['active' => $active, 'posts' => $rows];
    }

    /**
     * Captions of one language for several platforms in ONE text call:
     * platform value => {caption, hashtags}.
     *
     * @param  list<SocialPlatform>  $platforms
     * @return array<string, array{caption: string, hashtags: list<string>}>
     */
    private static function captions(AiSession $session, StoreProductView $view, array $platforms, string $locale, string $languageName, string $storeName, SocialTone $tone = SocialTone::Friendly, bool $hashtags = true): array
    {
        $rules = [];

        foreach ($platforms as $platform) {
            $rules[] = '"'.$platform->value.'": '.$platform->style().($hashtags ? ' At most '.$platform->maxHashtags().' hashtags.' : '');
        }

        $answer = AiActionRunner::json($session->client(AiAction::SocialCaption), [
            ['role' => 'system', 'content' => 'You write social media posts for an online store. Answer ONLY with a JSON object {"posts": {<platform>: {"caption": string, "hashtags": [string]}}} with exactly these platforms: '
                .implode(', ', array_map(static fn (SocialPlatform $platform): string => $platform->value, $platforms)).'. '
                .'Write every caption and hashtag in '.$languageName.' ('.$locale.'). Hashtags without spaces. Never invent discounts, prices or facts that are not given. Do not put the link or the hashtags inside the caption. '.$tone->instruction()
                .($hashtags ? '' : ' Return an empty "hashtags" array and use no emojis.')
                ."\nPlatform rules:\n".implode("\n", $rules)],
            ['role' => 'user', 'content' => (string) json_encode([
                'store' => $storeName,
                'product' => $view->name,
                'summary' => $view->summary !== null ? mb_substr(strip_tags($view->summary), 0, 400) : null,
                'description' => $view->description !== null ? mb_substr(strip_tags($view->description), 0, 800) : null,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        ], 0.8);

        $parsed = self::parse($answer, $platforms);

        return $hashtags ? $parsed : array_map(static fn (array $row): array => ['caption' => $row['caption'], 'hashtags' => []], $parsed);
    }

    /**
     * @param  array<string, mixed>  $answer
     * @param  list<SocialPlatform>  $platforms
     * @return array<string, array{caption: string, hashtags: list<string>}>
     */
    public static function parse(array $answer, array $platforms): array
    {
        $posts = is_array($answer['posts'] ?? null) ? $answer['posts'] : $answer;
        $result = [];

        foreach ($platforms as $platform) {
            $row = $posts[$platform->value] ?? null;
            $caption = is_array($row) ? trim((string) ($row['caption'] ?? '')) : '';

            if ($caption === '') {
                continue;
            }

            $result[$platform->value] = [
                'caption' => $caption,
                'hashtags' => collect(is_array($row['hashtags'] ?? null) ? $row['hashtags'] : [])
                    ->map(static fn (mixed $tag): string => '#'.ltrim(preg_replace('/\s+/u', '', (string) $tag) ?? '', '#'))
                    ->filter(static fn (string $tag): bool => mb_strlen($tag) > 1)
                    ->unique()
                    ->take($platform->maxHashtags())
                    ->values()
                    ->all(),
            ];
        }

        if ($result === []) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'No caption returned.');
        }

        return $result;
    }

    /**
     * One square lifestyle image of the product (from its real photo when there is one),
     * stored on the store's public disk. Returns the path.
     */
    private function image(AiSession $session, StoreProduct $product, StoreProductView $view, bool $useReference = true): string
    {
        $reference = $useReference ? ProductImageReader::main($product) : null;
        $prompt = 'A scroll-stopping square social media photo for the product "'.$view->name.'": the product as the clear hero in a clean, bright lifestyle setting, natural light, soft shadows, premium e-commerce look. No text, no logos, no watermarks, no people\'s faces.'
            .($reference !== null ? ' Keep the product exactly as in the reference photo: same shape, colours and details.' : '');
        // OpenAI images (edits from the real photo when there is one) through AiSession::images.
        $binary = $session->images(AiAction::SocialImage, $prompt, '1024x1024', 1, $reference)[0];

        $path = StoreProductSocialPost::DIRECTORY.'/'.$product->id.'/'.Str::lower(Str::random(20)).'.png';
        Storage::disk('public')->put($path, $binary);

        return $path;
    }

    /**
     * Caption + link + hashtags trimmed to the platform limit (hashtags dropped first,
     * then the caption shortened).
     *
     * @param  list<string>  $hashtags
     */
    public static function compose(string $caption, array $hashtags, string $link, int $max): string
    {
        $tags = $hashtags;

        while (true) {
            $text = trim($caption."\n\n".$link.($tags !== [] ? "\n".implode(' ', $tags) : ''));

            if (mb_strlen($text) <= $max || $tags === []) {
                break;
            }

            array_pop($tags);
        }

        if (mb_strlen($text) > $max) {
            $room = max(1, $max - mb_strlen($link) - 3);
            $text = rtrim(mb_substr($caption, 0, $room - 1)).'…'."\n\n".$link;
        }

        return $text;
    }

    private function isActive(StoreProductSocialPost $post): bool
    {
        return $post->status->isActive() && $post->requested_at !== null && $post->requested_at->gt(now()->subMinutes(self::STALE_MINUTES));
    }

    /**
     * @param  iterable<StoreProductSocialPost>  $posts
     */
    private function failAll(iterable $posts, string $message): void
    {
        foreach ($posts as $post) {
            $this->posts->update($post, ['status' => AiRunStatus::Failed, 'error' => mb_substr($message, 0, 500)]);
        }
    }

    private function notify(?StoreProductSocialPost $post, string $event, string $productName, StoreProduct $product): void
    {
        try {
            $recipient = $post?->requested_by !== null ? $this->staff->find($post->requested_by) : null;

            if ($recipient instanceof VendorStaff) {
                $route = $product->isOwn() ? 'catalog.own-products.edit' : 'catalog.products.edit';
                Notification::send([$recipient], new ProductAiToolNotification($event, ['product' => $productName], vendor_route($route, ['product' => $product->id, 'ai' => 'social'])));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
