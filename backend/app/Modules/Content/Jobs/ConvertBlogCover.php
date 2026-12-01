<?php

namespace App\Modules\Content\Jobs;

use App\Modules\Content\Models\BlogPost;
use App\Modules\Content\Repositories\Contracts\BlogPostRepositoryContract;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Converts a blog cover that is not AVIF yet (stored before decision #171) to the
 * BlogCover AVIF set and points the post at it. New uploads are converted on upload by
 * BlogPostService, so for them this is a no-op. A cover replaced meanwhile is ignored.
 */
class ConvertBlogCover implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $postId) {}

    public function handle(BlogPostRepositoryContract $posts, ImageOptimizer $optimizer): void
    {
        /** @var BlogPost|null $post */
        $post = $posts->find($this->postId);
        $path = $post?->cover_path;

        if ($post === null || $path === null || $optimizer->isOptimized(BlogPost::COVER_DISK, $path, ImagePlacement::BlogCover)) {
            return;
        }

        $stored = $optimizer->convertStored(BlogPost::COVER_DISK, $path, ImagePlacement::BlogCover);

        if ($stored === null || $post->refresh()->cover_path !== $path) {
            return;
        }

        $old = array_diff(array_filter([$post->cover_path, $post->cover_webp_path, $post->cover_avif_path]), $stored->paths());
        $posts->update($post, ['cover_path' => $stored->path, 'cover_avif_path' => $stored->path, 'cover_webp_path' => null]);
        Storage::disk(BlogPost::COVER_DISK)->delete(array_values($old));
    }
}
