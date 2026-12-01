<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\MediaConversionStatus;
use App\Modules\Catalog\Enums\MediaType;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use App\Shared\Media\ImageVariant;
use App\Shared\Media\StoredImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

/**
 * Gallery item (image or video, MediaType) of a central product (central DB, `public` disk under catalog/) or of a
 * vendor-own product (tenant DB, tenant-suffixed `public` disk). No fixed connection:
 * the relation inherits the owner's connection. Images are stored as AVIF at upload
 * (ImageOptimizer, decision #170): `path` IS the AVIF main file, `avif_path` = `path`,
 * `webp_path` null, with `-card` / `-thumb` / `-og.jpg` copies beside it. Rows from
 * before #170 keep their original + webp / avif derivatives until the backfill. Videos
 * get an optional AVIF poster frame (GenerateVideoPoster) and are never primary. Owners expose `media()` = images only and `gallery()` = everything.
 *
 * @property int $id
 * @property string $mediable_type
 * @property int $mediable_id
 * @property MediaType $type
 * @property string $disk
 * @property string $path
 * @property string|null $webp_path
 * @property string|null $avif_path
 * @property string|null $poster_path
 * @property string|null $mime_type
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property MediaConversionStatus $conversion_status
 * @property bool $is_primary
 * @property int $sort_order
 */
class CatalogMedia extends Model
{
    protected $table = 'catalog_media';

    /**
     * @var list<string>
     */
    protected $fillable = ['type', 'disk', 'path', 'poster_path', 'webp_path', 'avif_path', 'mime_type', 'size', 'width', 'height', 'conversion_status', 'is_primary', 'sort_order'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'conversion_status' => MediaConversionStatus::class,
            'is_primary' => 'boolean',
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function mediable(): MorphTo
    {
        return $this->morphTo();
    }

    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }

    /**
     * URL to show: the AVIF main file (decision #170) / the AVIF derivative of a pre-#170
     * row once converted, else the WebP derivative, else the ORIGINAL file, so a fresh
     * upload never renders as a broken image. Videos always use the original.
     */
    public function bestUrl(): string
    {
        if (! $this->isVideo() && $this->conversion_status === MediaConversionStatus::Done) {
            $derivative = $this->avif_path ?? $this->webp_path;

            if ($derivative !== null) {
                return Storage::disk($this->disk)->url($derivative);
            }
        }

        return $this->url();
    }

    /**
     * URL of a sized copy (`card` 600 px, `thumb` 240 px). Only images stored by the
     * ImageOptimizer (AVIF main `path`) have copies; anything else answers bestUrl().
     */
    public function sizedUrl(string $size): string
    {
        return ! $this->isVideo() && $this->isOptimized() ? (string) ImageVariant::url($this->url(), $size) : $this->bestUrl();
    }

    /**
     * True when `path` is the ImageOptimizer AVIF main file (copies beside it).
     */
    public function isOptimized(): bool
    {
        return str_ends_with(strtolower($this->path), '.avif');
    }

    /**
     * Image columns for a file written by the ImageOptimizer: the main file is the AVIF
     * (`avif_path` = `path`, no webp) and the conversion is done; a file kept as
     * uploaded (SVG, animated GIF) is "skipped".
     *
     * @return array{path: string, avif_path: string|null, webp_path: null, mime_type: string, size: int, width: int|null, height: int|null, conversion_status: MediaConversionStatus}
     */
    public static function storedImageAttributes(StoredImage $stored): array
    {
        return [
            'path' => $stored->path,
            'avif_path' => $stored->converted ? $stored->path : null,
            'webp_path' => null,
            'mime_type' => $stored->mime,
            'size' => $stored->size,
            'width' => $stored->width,
            'height' => $stored->height,
            'conversion_status' => $stored->converted ? MediaConversionStatus::Done : MediaConversionStatus::Skipped,
        ];
    }

    public function isVideo(): bool
    {
        return $this->type === MediaType::Video;
    }

    public function posterUrl(): ?string
    {
        return $this->poster_path !== null ? Storage::disk($this->disk)->url($this->poster_path) : null;
    }

    /**
     * Every stored file of the item (original + derivatives + the optimizer's sized
     * copies + poster), for deleting the item.
     *
     * @return list<string>
     */
    public function paths(): array
    {
        $optimizer = app(ImageOptimizer::class);
        $copies = [];

        if (! $this->isVideo() && $this->isOptimized()) {
            $copies = array_values($optimizer->copyPaths($this->path, ImagePlacement::Product));
        }

        if ($this->poster_path !== null) {
            $copies = [...$copies, ...array_values($optimizer->copyPaths($this->poster_path, ImagePlacement::Poster))];
        }

        return array_values(array_unique(array_filter([$this->path, $this->webp_path, $this->avif_path, $this->poster_path, ...$copies])));
    }

    public function avifUrl(): ?string
    {
        return $this->avif_path !== null ? Storage::disk($this->disk)->url($this->avif_path) : null;
    }

    public function webpUrl(): ?string
    {
        return $this->webp_path !== null ? Storage::disk($this->disk)->url($this->webp_path) : null;
    }
}
