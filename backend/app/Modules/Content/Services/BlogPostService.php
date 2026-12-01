<?php

namespace App\Modules\Content\Services;

use App\Modules\Content\DTOs\BlogPostData;
use App\Modules\Content\Enums\PostStatus;
use App\Modules\Content\Models\BlogPost;
use App\Modules\Content\Repositories\Contracts\BlogPostRepositoryContract;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use App\Shared\Services\BaseService;
use Illuminate\Http\UploadedFile;

/**
 * Blog posts (ADM-081 / 081a): CRUD, publish (now or scheduled), archive, and the
 * cover upload (AVIF through the shared ImageOptimizer).
 */
class BlogPostService extends BaseService
{
    public function __construct(private readonly BlogPostRepositoryContract $posts) {}

    public function create(BlogPostData $data): BlogPost
    {
        $attributes = $data->attributes();

        if ($data->cover !== null) {
            $attributes = [...$attributes, ...$this->storeCover($data->cover)];
        }

        /** @var BlogPost $post */
        $post = $this->posts->create($attributes);

        return $post;
    }

    public function update(BlogPost $post, BlogPostData $data): BlogPost
    {
        $attributes = $data->attributes();
        $previous = array_filter([$post->cover_path, $post->cover_webp_path, $post->cover_avif_path]);
        $replaced = false;

        if ($data->cover !== null) {
            $attributes = [...$attributes, ...$this->storeCover($data->cover)];
            $replaced = true;
        } elseif ($data->removeCover) {
            $attributes['cover_path'] = $attributes['cover_webp_path'] = $attributes['cover_avif_path'] = null;
            $replaced = true;
        }

        /** @var BlogPost $post */
        $post = $this->posts->update($post, $attributes);

        if ($replaced && $previous !== []) {
            $this->deleteCover($previous);
        }

        return $post;
    }

    public function publish(BlogPost $post): BlogPost
    {
        /** @var BlogPost $post */
        $post = $this->posts->update($post, [
            'status' => PostStatus::Published,
            'published_at' => $post->published_at ?? now(),
        ]);

        return $post;
    }

    public function archive(BlogPost $post): BlogPost
    {
        /** @var BlogPost $post */
        $post = $this->posts->update($post, ['status' => PostStatus::Archived]);

        return $post;
    }

    public function delete(BlogPost $post): void
    {
        $files = array_filter([$post->cover_path, $post->cover_webp_path, $post->cover_avif_path]);
        $this->posts->delete($post);

        if ($files !== []) {
            $this->deleteCover($files);
        }
    }

    /**
     * The cover is stored as AVIF (ImagePlacement::BlogCover: main + `-card` + `-og.jpg`),
     * so the AVIF source is the file itself and there is no WebP derivative.
     *
     * @return array{cover_path: string, cover_avif_path: string|null, cover_webp_path: null}
     */
    private function storeCover(UploadedFile $cover): array
    {
        $stored = app(ImageOptimizer::class)->store($cover, BlogPost::COVER_DIRECTORY, BlogPost::COVER_DISK, ImagePlacement::BlogCover);

        return ['cover_path' => $stored->path, 'cover_avif_path' => $stored->converted ? $stored->path : null, 'cover_webp_path' => null];
    }

    /**
     * @param  array<int, string>  $paths
     */
    private function deleteCover(array $paths): void
    {
        foreach (array_unique($paths) as $path) {
            app(ImageOptimizer::class)->delete(BlogPost::COVER_DISK, $path, ImagePlacement::BlogCover);
        }
    }
}
