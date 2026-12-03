<?php

namespace App\Modules\Ai\Services\Product;

use App\Modules\Ai\Enums\AiRunKind;
use App\Modules\Ai\Enums\AiRunOutcome;
use App\Modules\Ai\Models\StoreProductAiRun;
use App\Modules\Ai\Models\StoreProductPriceData;
use App\Modules\Ai\Models\StoreProductSocialPost;
use App\Modules\Ai\Repositories\Contracts\StoreProductAiRunRepositoryContract;
use App\Modules\Ai\Repositories\Contracts\StoreProductPriceDataRepositoryContract;
use App\Modules\Ai\Repositories\Contracts\StoreProductSocialPostRepositoryContract;
use App\Modules\Ai\Services\PriceFinder\PriceMath;
use App\Modules\Billing\Services\EffectivePlanLimits;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Identity\Repositories\Contracts\VendorStaffRepositoryContract;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use App\Shared\Money\Money;
use App\Shared\Services\BaseService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * History of the product AI actions (decision #218): one StoreProductAiRun per "Generate
 * social media posts" / "Fetch AI price data" request. The posts / price rows the run wrote
 * carry its id; when its jobs finish, sync*() derives the run state (ready / partial /
 * failed) and freezes a snapshot of the results. Runs older than the plan's history days
 * (`ai_social_history_days` 90 / `ai_price_history_days` 30 by default, null = kept) are
 * pruned whenever a run starts or History is read.
 */
class ProductAiRunService extends BaseService
{
    public function __construct(
        private readonly StoreProductAiRunRepositoryContract $runs,
        private readonly StoreProductSocialPostRepositoryContract $posts,
        private readonly StoreProductPriceDataRepositoryContract $prices,
        private readonly CountryRepositoryContract $countries,
        private readonly EffectivePlanLimits $limits,
        private readonly VendorStaffRepositoryContract $staff,
    ) {}

    /**
     * @param  array<string, mixed>  $settings
     */
    public function start(StoreProduct $product, AiRunKind $kind, array $settings, int $items, ?int $staffId): StoreProductAiRun
    {
        $this->prune($kind);

        /** @var StoreProductAiRun $run */
        $run = $this->runs->create([
            'store_product_id' => $product->id,
            'kind' => $kind,
            'status' => AiRunOutcome::Queued,
            'settings' => $settings,
            'items' => $items,
            'requested_by' => $staffId,
        ]);

        return $run;
    }

    /**
     * Re-derives a social run from its posts; freezes the snapshot once nothing is working.
     */
    public function syncSocial(int $runId): void
    {
        $run = $this->runs->find($runId);

        if (! $run instanceof StoreProductAiRun) {
            return;
        }

        $rows = $this->posts->query()->where('run_id', $runId)->orderBy('platform')->orderBy('locale')->get();
        $active = $rows->contains(static fn (StoreProductSocialPost $post): bool => $post->status->isActive());
        $failed = $rows->filter(static fn (StoreProductSocialPost $post): bool => $post->status->value === 'failed')->count();
        $disk = Storage::disk('public');

        $results = $rows->map(static fn (StoreProductSocialPost $post): array => [
            'platform' => $post->platform->value,
            'platform_label' => $post->platform->label(),
            'locale' => $post->locale,
            'caption' => $post->caption,
            'hashtags' => $post->hashtags ?? [],
            'text' => $post->text,
            'image' => $post->image_path !== null ? $disk->url($post->image_path) : null,
            'error' => $post->status->value === 'failed' ? $post->error : null,
        ])->values()->all();

        $this->finish($run, $active, $rows->count(), $failed, ['posts' => $results]);
    }

    /**
     * Re-derives a price run from its country rows.
     */
    public function syncPrice(int $runId): void
    {
        $run = $this->runs->find($runId);

        if (! $run instanceof StoreProductAiRun) {
            return;
        }

        $rows = $this->prices->query()->where('run_id', $runId)->get();
        $active = $rows->contains(static fn (StoreProductPriceData $row): bool => $row->status->isActive());
        $failed = $rows->filter(static fn (StoreProductPriceData $row): bool => $row->status->value === 'failed')->count();
        $names = $this->countryNames($rows->pluck('country_id')->all());
        $isos = $this->countries->query()->whereKey($rows->pluck('country_id')->all())->pluck('iso2', 'id')->all();

        $results = $rows->map(static fn (StoreProductPriceData $row): array => [
            'country_id' => $row->country_id,
            'country' => $names[$row->country_id] ?? (string) $row->country_id,
            'iso2' => isset($isos[$row->country_id]) ? (string) $isos[$row->country_id] : null,
            'failed' => $row->status->value === 'failed',
            'error' => $row->status->value === 'failed' ? $row->error : null,
            'min_minor' => $row->min_minor,
            'median_minor' => $row->median_minor,
            'max_minor' => $row->max_minor,
            'suggested_minor' => $row->suggested_minor,
            'sample_size' => $row->sample_size,
            'sources' => array_slice($row->sources ?? [], 0, 12),
        ])->values()->all();

        $this->finish($run, $active, $rows->count(), $failed, ['countries' => $results]);
    }

    /**
     * History list of the modal, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function history(StoreProduct $product, AiRunKind $kind): array
    {
        $this->prune($kind);

        $runs = $this->runs->forProduct($product->id, $kind);
        $names = $this->staff->query()->whereKey($runs->pluck('requested_by')->filter()->unique()->all())->get()
            ->mapWithKeys(static fn ($staff): array => [(int) $staff->id => (string) $staff->name])->all();

        return $runs->map(fn (StoreProductAiRun $run): array => $this->present($run) + ['by' => $names[$run->requested_by] ?? null])->values()->all();
    }

    public function count(StoreProduct $product, AiRunKind $kind): int
    {
        return $this->runs->countForProduct($product->id, $kind);
    }

    public function find(StoreProduct $product, AiRunKind $kind, int $id): StoreProductAiRun
    {
        return $this->runs->findForProduct($product->id, $kind, $id) ?? abort(404);
    }

    public function latest(StoreProduct $product, AiRunKind $kind): ?StoreProductAiRun
    {
        return $this->runs->latestForProduct($product->id, $kind);
    }

    /**
     * Cancels the active posts / country fetches of the product (decision #218): they are
     * marked failed ("Cancelled"), the queued job skips them and the runs are settled.
     * Returns how many were stopped.
     */
    public function cancel(StoreProduct $product, AiRunKind $kind): int
    {
        $query = $kind === AiRunKind::Social ? $this->posts->query() : $this->prices->query();
        $rows = $query->where('store_product_id', $product->id)->whereIn('status', ['queued', 'running'])->get();

        foreach ($rows as $row) {
            $row->forceFill(['status' => 'failed', 'error' => (string) __('ai::actions.cancelled_item')])->save();
        }

        foreach ($rows->pluck('run_id')->filter()->unique() as $runId) {
            $kind === AiRunKind::Social ? $this->syncSocial((int) $runId) : $this->syncPrice((int) $runId);
        }

        return $rows->count();
    }

    public function delete(StoreProductAiRun $run): void
    {
        $this->runs->delete($run);
    }

    /**
     * One history row (with its frozen results for "View").
     *
     * @return array<string, mixed>
     */
    public function present(StoreProductAiRun $run): array
    {
        $settings = $run->settings ?? [];
        $results = $run->results ?? [];

        if ($run->kind === AiRunKind::Price) {
            $results['countries'] = array_map(static fn (array $row): array => $row + [
                'min' => isset($row['min_minor']) ? Money::ofMinor((int) $row['min_minor'])->format() : null,
                'median' => isset($row['median_minor']) ? Money::ofMinor((int) $row['median_minor'])->format() : null,
                'max' => isset($row['max_minor']) ? Money::ofMinor((int) $row['max_minor'])->format() : null,
                'suggested' => isset($row['suggested_minor']) ? Money::ofMinor((int) $row['suggested_minor'])->format() : null,
            ], $results['countries'] ?? []);
        }

        $countries = $results['countries'] ?? [];
        $summary = $run->kind === AiRunKind::Price ? [
            'countries' => implode(' · ', array_map(static fn (array $row): string => (string) ($row['iso2'] ?? $row['country'] ?? ''), $countries))
                ?: implode(' · ', array_map('strval', $this->isoCodes((array) ($settings['country_ids'] ?? [])))),
            'offers' => array_sum(array_map(static fn (array $row): int => (int) ($row['sample_size'] ?? 0), $countries)),
            'median' => ($median = PriceMath::median(array_values(array_filter(array_map(static fn (array $row): ?int => isset($row['median_minor']) ? (int) $row['median_minor'] : null, $countries))))) !== null ? Money::ofMinor($median)->format() : null,
        ] : [
            'networks' => array_values((array) ($settings['platforms'] ?? [])),
            'languages' => implode(' + ', array_map('strtoupper', (array) ($settings['locales'] ?? []))),
            'image' => (bool) ($settings['with_image'] ?? false),
        ];

        return [
            'id' => $run->id,
            'summary' => $summary,
            'status' => $run->status->value,
            'status_label' => (string) __('ai::actions.history.status.'.$run->status->value),
            'tone' => $run->status->tone(),
            'active' => $run->status->isActive(),
            'date' => $run->created_at->translatedFormat('j M Y, H:i'),
            'age' => $run->created_at->diffForHumans(),
            'items' => $run->items,
            'failed_items' => $run->failed_items,
            'settings' => $settings,
            'results' => $results,
        ];
    }

    /**
     * Days the history of a kind is kept for the current store (null = forever).
     */
    public function retentionDays(AiRunKind $kind): ?int
    {
        $tenantId = (int) tenant()?->getTenantKey();

        return $tenantId > 0 ? $this->limits->for($kind->historyLimit(), $tenantId) : null;
    }

    private function prune(AiRunKind $kind): void
    {
        try {
            $days = $this->retentionDays($kind);

            if ($days !== null) {
                $this->runs->pruneBefore($kind, Carbon::now()->subDays(max(1, $days)));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  array<string, mixed>  $results
     */
    private function finish(StoreProductAiRun $run, bool $active, int $items, int $failed, array $results): void
    {
        if ($active) {
            $this->runs->update($run, ['status' => AiRunOutcome::Running, 'items' => $items]);

            return;
        }

        $status = match (true) {
            $items === 0 || $failed >= $items => AiRunOutcome::Failed,
            $failed > 0 => AiRunOutcome::Partial,
            default => AiRunOutcome::Ready,
        };

        $this->runs->update($run, ['status' => $status, 'items' => $items, 'failed_items' => $failed, 'results' => $results, 'finished_at' => now()]);
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<string>
     */
    private function isoCodes(array $ids): array
    {
        return $this->countries->query()->whereKey(array_map('intval', $ids))->pluck('iso2')->map(static fn ($code): string => (string) $code)->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function countryNames(array $ids): array
    {
        return $this->countries->query()->whereKey($ids)->get()->mapWithKeys(static fn ($country): array => [(int) $country->id => (string) $country->name])->all();
    }
}
