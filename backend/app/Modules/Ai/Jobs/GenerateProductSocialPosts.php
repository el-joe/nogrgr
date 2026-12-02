<?php

namespace App\Modules\Ai\Jobs;

use App\Modules\Ai\Services\SocialPosts\SocialPostService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Writes the queued social posts of one request (tenant-aware). Not retried automatically:
 * the vendor regenerates from the product modal.
 */
class GenerateProductSocialPosts implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 420;

    /**
     * @param  list<int>  $postIds
     */
    public function __construct(public readonly int $storeProductId, public readonly array $postIds, public readonly bool $withImage) {}

    public function handle(SocialPostService $posts): void
    {
        $posts->run($this->storeProductId, $this->postIds, $this->withImage);
    }
}
