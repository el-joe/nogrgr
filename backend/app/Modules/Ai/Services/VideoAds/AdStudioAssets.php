<?php

namespace App\Modules\Ai\Services\VideoAds;

use App\Modules\Catalog\DTOs\Vendor\StoreProductView;
use App\Modules\Catalog\Models\CatalogMedia;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\StoreSettingsService;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Scene images of the Ad Studio (step 4, design 345:12194). An image is referenced by
 * the client as `gallery:<n>` (the product's n-th photo — own product: store media,
 * imported product: central media read from the central disk, nothing copied) or
 * `draft:<uuid>.<ext>` (an upload or an AI-generated scene, saved on the store's public
 * disk under `ai-ads/drafts/`). The generator copies the chosen ones into the ad folder.
 */
class AdStudioAssets
{
    public const DRAFTS = 'ai-ads/drafts';

    public const MIMES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public const MAX_GALLERY = 12;

    /**
     * @return list<array{ref: string, url: string}>
     */
    public function gallery(StoreProduct $product, StoreProductView $view): array
    {
        $urls = $view->thumbImageUrls !== [] ? $view->thumbImageUrls : $view->imageUrls;
        $items = [];

        foreach ($this->media($product)->take(self::MAX_GALLERY)->values() as $index => $media) {
            $url = $urls[$index] ?? $view->imageUrls[$index] ?? null;

            if (is_string($url) && $url !== '') {
                $items[] = ['ref' => 'gallery:'.$index, 'url' => $url];
            }
        }

        return $items;
    }

    public static function isRef(string $ref): bool
    {
        return preg_match('/^gallery:\d{1,2}$/', $ref) === 1 || preg_match('/^draft:[a-f0-9\-]{36}\.(png|jpg|webp)$/', $ref) === 1;
    }

    /**
     * Bytes of a referenced image (null when it is gone or not an image).
     *
     * @return array{binary: string, mime: string, extension: string}|null
     */
    public function read(StoreProduct $product, string $ref): ?array
    {
        if (! self::isRef($ref)) {
            return null;
        }

        [$kind, $value] = explode(':', $ref, 2);

        try {
            if ($kind === 'draft') {
                $disk = Storage::disk('public');
                $path = self::DRAFTS.'/'.$value;
                $binary = $disk->exists($path) ? $disk->get($path) : null;
            } else {
                $media = $this->media($product)->values()->get((int) $value);
                $binary = $media instanceof CatalogMedia ? ($product->isOwn()
                    ? Storage::disk($media->disk)->get($media->path)
                    : tenancy()->central(static fn (): ?string => Storage::disk($media->disk)->get($media->path))) : null;
            }
        } catch (Throwable) {
            return null;
        }

        if (! is_string($binary) || $binary === '') {
            return null;
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($binary);

        if (! isset(self::MIMES[$mime])) {
            return self::toPng($binary);
        }

        return ['binary' => $binary, 'mime' => $mime, 'extension' => self::MIMES[$mime]];
    }

    /**
     * Catalogue photos are stored as AVIF (decision #88 optimiser): GD turns them (or any
     * other image GD reads) into a PNG for ffmpeg and the image API.
     *
     * @return array{binary: string, mime: string, extension: string}|null
     */
    private static function toPng(string $binary): ?array
    {
        $image = @imagecreatefromstring($binary);

        if ($image === false) {
            return null;
        }

        imagesavealpha($image, true);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png !== '' ? ['binary' => $png, 'mime' => 'image/png', 'extension' => 'png'] : null;
    }

    /**
     * Saves an image (upload or AI scene) as a draft and returns its client reference.
     *
     * @return array{ref: string, url: string}
     */
    public function storeDraft(string $binary, string $extension): array
    {
        $name = Str::uuid()->toString().'.'.(in_array($extension, self::MIMES, true) ? $extension : 'png');
        Storage::disk('public')->put(self::DRAFTS.'/'.$name, $binary);

        return ['ref' => 'draft:'.$name, 'url' => self::publicUrl(self::DRAFTS.'/'.$name)];
    }

    /**
     * @return array{ref: string, url: string}
     */
    public function storeUpload(UploadedFile $file): array
    {
        $mime = (string) $file->getMimeType();

        return $this->storeDraft((string) file_get_contents((string) $file->getRealPath()), self::MIMES[$mime] ?? 'png');
    }

    public function url(StoreProduct $product, StoreProductView $view, string $ref): ?string
    {
        if (str_starts_with($ref, 'draft:')) {
            $path = self::DRAFTS.'/'.substr($ref, 6);

            return Storage::disk('public')->exists($path) ? self::publicUrl($path) : null;
        }

        foreach ($this->gallery($product, $view) as $item) {
            if ($item['ref'] === $ref) {
                return $item['url'];
            }
        }

        return null;
    }

    /**
     * Public URL of a file on the store's public disk: served by the tenant asset route
     * (`/tenancy/assets/…` on the store's host), like own-product images.
     */
    public static function publicUrl(string $path): string
    {
        $tenant = tenant();

        return $tenant instanceof Tenant
            ? StoreSettingsService::assetOrigin($tenant).'/tenancy/assets/'.ltrim($path, '/')
            : Storage::disk('public')->url($path);
    }

    /**
     * @return Collection<int, CatalogMedia>
     */
    private function media(StoreProduct $product): Collection
    {
        $query = $product->isOwn() ? $product->media() : $product->centralProduct?->media();

        return $query?->get() ?? collect();
    }
}
