<?php

namespace App\Modules\Ai\Jobs;

use App\Modules\Ai\Enums\SocialTone;
use App\Modules\Ai\Services\Product\ProductAiRunService;
use App\Modules\Ai\Services\SocialPosts\SocialPostService;
use App\Shared\Support\Concerns\RunsOnLongQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Writes the queued social posts of one request (tenant-aware), then settles its History
 * run (decision #218). Not retried automatically: the vendor regenerates from the modal.
 */
class GenerateProductSocialPosts implements ShouldQueue
{
    use Queueable, RunsOnLongQueue;

    public int $tries = 1;

    public int $timeout = 420;

    /**
     * @param  list<int>  $postIds
     */
    public function __construct(
        public readonly int $storeProductId,
        public readonly array $postIds,
        public readonly bool $withImage,
        public readonly ?int $runId = null,
        public readonly string $tone = 'friendly',
        public readonly bool $hashtags = true,
        public readonly bool $useReference = true,
    ) {
        $this->onLongQueue();
    }

    public function handle(SocialPostService $posts, ProductAiRunService $runs): void
    {
        try {
            $posts->run($this->storeProductId, $this->postIds, $this->withImage, SocialTone::tryFrom($this->tone) ?? SocialTone::Friendly, $this->hashtags, $this->useReference);
        } finally {
            if ($this->runId !== null) {
                $runs->syncSocial($this->runId);
            }
        }
    }
}
