<?php

namespace App\Modules\Ai\Http\Controllers\Vendor;

use App\Modules\Ai\DataTables\VideoAdDataTable;
use App\Modules\Ai\Enums\VideoAdAspect;
use App\Modules\Ai\Enums\VideoAdFormat;
use App\Modules\Ai\Enums\VideoAdGoal;
use App\Modules\Ai\Enums\VideoAdPlatform;
use App\Modules\Ai\Enums\VideoAdStatus;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Http\Requests\Vendor\StudioAdRequest;
use App\Modules\Ai\Http\Requests\Vendor\StudioImagesRequest;
use App\Modules\Ai\Http\Requests\Vendor\StudioSampleRequest;
use App\Modules\Ai\Http\Requests\Vendor\StudioScriptRequest;
use App\Modules\Ai\Services\VideoAds\AdStudioService;
use App\Modules\Ai\Services\VideoAds\Music\AdMusicLibrary;
use App\Modules\Ai\Services\VideoAds\VideoAdStudioService;
use App\Modules\Ai\Support\AiActions;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * "Create your Ad" Ad Studio (approved design 345:11453, decision #219) + Ads & Marketing ›
 * AI Advertising Studio: the Advertising Library page + table, the modal fragment (remote
 * modal), the product picker, script draft, "Generate 2 more" scenes, uploads, voice
 * samples, music previews, Generate (429 = monthly `ai_ads` quota reached), live status,
 * Cancel render, Try again, versions, exports (.srt, cover, other sizes), Delete, Download.
 * Permissions: marketing.ads.view (page, table, modal, history, status, versions, music,
 * download, exports) / marketing.ads.manage (products, script, images, upload, sample,
 * generate, cancel, export size, retry, delete). Tenant DB only.
 */
class AdStudioController extends Controller
{
    public function __construct(
        private readonly VideoAdStudioService $studio,
        private readonly AdStudioService $adStudio,
    ) {}

    public function index(Request $request): View
    {
        $tenantId = $this->tenantId();
        $quota = $this->studio->quota($tenantId);
        $requested = filter_var($request->query('ad'), FILTER_VALIDATE_INT);

        return view('ai::vendor.ad-studio.index', [
            'canManage' => $this->canManage($request),
            'configured' => AiActions::available(...AiActions::videoAd()),
            'unavailableReason' => AiActions::reason(...AiActions::videoAd()),
            'quota' => $quota,
            'active' => $this->studio->activeCount(),
            'platforms' => VideoAdPlatform::options(),
            'statuses' => [
                VideoAdStatus::Queued->value => (string) __('ai::ad_studio.library.in_progress'),
                VideoAdStatus::Ready->value => VideoAdStatus::Ready->label(),
                VideoAdStatus::Failed->value => VideoAdStatus::Failed->label(),
            ],
            'openAd' => is_int($requested) ? $requested : null,
            'startProduct' => $this->studio->productCard(filter_var($request->query('product'), FILTER_VALIDATE_INT) ?: null),
        ]);
    }

    public function data(Request $request, VideoAdDataTable $table): JsonResponse
    {
        return $table->forStaff($this->canManage($request))->toJsonFromRequest($request, VideoAdDataTable::FILTERS);
    }

    public function products(Request $request): JsonResponse
    {
        $term = $request->query('q');

        return response()->json($this->studio->searchProducts(is_string($term) ? mb_substr($term, 0, 100) : null, (int) $request->query('page', '1')));
    }

    /**
     * "Create your Ad" modal body (remote-modal fragment, design 345:11453): ?product=<id>
     * opens it for that product (product picker without), ?ad=<id> on that ad's result.
     */
    public function studio(Request $request): View|JsonResponse
    {
        $productId = filter_var($request->query('product'), FILTER_VALIDATE_INT) ?: null;
        $adId = filter_var($request->query('ad'), FILTER_VALIDATE_INT) ?: null;

        try {
            $product = $productId !== null ? $this->adStudio->product($productId) : null;
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 404);
        }

        return view('ai::vendor.ad-studio.studio', [
            'studio' => $this->adStudio->modal($product, $this->tenantId(), $this->canManage($request), $adId),
        ]);
    }

    public function script(StudioScriptRequest $request): JsonResponse
    {
        try {
            $script = $this->adStudio->script(
                (int) $request->validated('product_id'),
                VideoAdFormat::from((string) $request->validated('format')),
                (int) $request->validated('duration'),
                (string) $request->validated('locale'),
                VideoAdGoal::from((string) $request->validated('goal')),
                array_values(array_map('strval', (array) $request->validated('placements', []))),
                $this->tenantId(),
            );
        } catch (AiQuotaExceededException $exception) {
            return JsonResponder::error($exception->getMessage(), 429);
        } catch (AiRequestException $exception) {
            report($exception);

            return JsonResponder::error((string) __('ai::ad_studio.errors.provider'), 502);
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 503);
        }

        return JsonResponder::success(data: ['script' => $script]);
    }

    public function images(StudioImagesRequest $request): JsonResponse
    {
        $aspect = $request->validated('aspect');

        try {
            $images = $this->adStudio->generateImages(
                (int) $request->validated('product_id'),
                VideoAdFormat::from((string) $request->validated('format')),
                is_string($aspect) ? VideoAdAspect::from($aspect) : null,
                (int) ($request->validated('count') ?? 2),
                (int) ($request->validated('offset') ?? 0),
                $this->tenantId(),
            );
        } catch (AiQuotaExceededException $exception) {
            return JsonResponder::error($exception->getMessage(), 429);
        } catch (AiRequestException $exception) {
            report($exception);

            return JsonResponder::error((string) __('ai::ad_studio.errors.provider'), 502);
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 503);
        }

        return JsonResponder::success(data: ['images' => $images]);
    }

    public function upload(StudioImagesRequest $request): JsonResponse
    {
        try {
            $image = $this->adStudio->upload((int) $request->validated('product_id'), $request->file('image'));
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success(data: ['image' => $image]);
    }

    public function sample(StudioSampleRequest $request): JsonResponse
    {
        try {
            $url = $this->adStudio->sample((string) $request->validated('voice'), (string) $request->validated('locale'));
        } catch (AiRequestException $exception) {
            report($exception);

            return JsonResponder::error((string) __('ai::ad_studio.errors.provider'), 502);
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 503);
        }

        return JsonResponder::success(data: ['url' => $url]);
    }

    public function music(string $track, AdMusicLibrary $library): BinaryFileResponse
    {
        abort_unless($library->exists($track), 404);

        return response()->file($library->path($track), ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'public, max-age=604800']);
    }

    /** "My ads" tab (newest first), refreshed while one of them renders. */
    public function history(Request $request): JsonResponse
    {
        $productId = filter_var($request->query('product'), FILTER_VALIDATE_INT) ?: null;

        return JsonResponder::success(data: [
            'ads' => $this->studio->history($productId, $this->canManage($request)),
            'total' => $this->studio->historyCount($productId),
        ]);
    }

    public function versions(Request $request, int $ad): JsonResponse
    {
        return JsonResponder::success(data: ['versions' => $this->studio->versions($this->studio->find($ad))]);
    }

    public function cancel(int $ad): JsonResponse
    {
        try {
            $this->studio->cancel($this->studio->find($ad));
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success((string) __('ai::ad_studio.studio.progress.cancelled'));
    }

    /** Captions (.srt) or the cover image of a ready ad. */
    public function export(int $ad, string $kind): Response|BinaryFileResponse|JsonResponse
    {
        $current = $this->studio->find($ad);

        if (! $current->isReady()) {
            return JsonResponder::error((string) __('ai::ad_studio.errors.not_ready'), 422);
        }

        if ($kind === 'srt') {
            return response($this->studio->srt($current), 200, [
                'Content-Type' => 'application/x-subrip; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="ad-'.$current->id.'.srt"',
            ]);
        }

        $disk = Storage::disk('public');
        abort_unless($current->poster_path !== null && $disk->exists($current->poster_path), 404);

        return response()->download($disk->path($current->poster_path), 'ad-'.$current->id.'-cover.'.pathinfo($current->poster_path, PATHINFO_EXTENSION));
    }

    /** "Also export" 1:1 / 16:9 (free re-render of a ready video). */
    public function exportSize(Request $request, int $ad): JsonResponse
    {
        $aspect = VideoAdAspect::tryFrom((string) $request->input('aspect'));

        if (! in_array($aspect, [VideoAdAspect::Vertical, VideoAdAspect::Square, VideoAdAspect::Landscape], true)) {
            return JsonResponder::error((string) __('ai::ad_studio.studio.errors.export'), 422);
        }

        try {
            $copy = $this->studio->exportSize($this->studio->find($ad), $aspect, $this->tenantId());
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success((string) __('ai::ad_studio.studio.result.export_queued'), ['ad' => $this->studio->present($copy->refresh(), true)]);
    }

    public function store(StudioAdRequest $request): JsonResponse
    {
        try {
            $ad = $this->studio->createFromStudio($request->toData(), $request->user('vendor')?->getKey(), $this->tenantId());
        } catch (AiQuotaExceededException $exception) {
            return JsonResponder::error($exception->getMessage(), 429, ['quota' => $exception->status->toClient()]);
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success((string) __('ai::ad_studio.queued'), [
            'ad' => $this->studio->present($ad->refresh(), true),
            'quota' => $this->studio->quota($this->tenantId())->toClient(),
        ]);
    }

    public function show(Request $request, int $ad): JsonResponse
    {
        return JsonResponder::success(data: ['ad' => $this->studio->present($this->studio->find($ad), $this->canManage($request))]);
    }

    public function retry(Request $request, int $ad): JsonResponse
    {
        try {
            $current = $this->studio->retry($this->studio->find($ad), $this->tenantId());
        } catch (AiQuotaExceededException $exception) {
            return JsonResponder::error($exception->getMessage(), 429, ['quota' => $exception->status->toClient()]);
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success((string) __('ai::ad_studio.queued'), ['ad' => $this->studio->present($current->refresh(), true)]);
    }

    public function destroy(int $ad): JsonResponse
    {
        $current = $this->studio->find($ad);

        if ($current->status->isActive()) {
            return JsonResponder::error((string) __('ai::ad_studio.errors.busy'), 422);
        }

        $this->studio->delete($current);

        return JsonResponder::success((string) __('ai::ad_studio.deleted'));
    }

    public function download(int $ad): BinaryFileResponse|JsonResponse
    {
        try {
            $file = $this->studio->download($this->studio->find($ad));
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return response()->download($file['path'], $file['name'])->deleteFileAfterSend($file['temporary']);
    }

    private function canManage(Request $request): bool
    {
        return $request->user('vendor')?->can('marketing.ads.manage') ?? false;
    }

    private function tenantId(): int
    {
        return (int) tenant()?->getTenantKey();
    }
}
