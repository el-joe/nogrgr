<?php

namespace App\Modules\Ai\Support;

use App\Modules\Catalog\Models\CatalogMedia;
use App\Modules\Catalog\Models\StoreProduct;
use finfo;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Bytes of a store product's main image for AI calls (own product: store media; imported
 * product: the central media, read from the central disk — nothing is copied). Null when
 * there is no readable PNG / JPEG / WebP.
 */
final class ProductImageReader
{
    /**
     * @return array{binary: string, mime: string, extension: string}|null
     */
    public static function main(StoreProduct $product): ?array
    {
        $media = $product->isOwn() ? $product->media()->first() : $product->centralProduct?->media()->first();

        if (! $media instanceof CatalogMedia) {
            return null;
        }

        try {
            $binary = $product->isOwn()
                ? Storage::disk($media->disk)->get($media->path)
                : tenancy()->central(static fn (): ?string => Storage::disk($media->disk)->get($media->path));
        } catch (Throwable) {
            return null;
        }

        if (! is_string($binary) || $binary === '') {
            return null;
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($binary);
        $extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

        return isset($extensions[$mime]) ? ['binary' => $binary, 'mime' => $mime, 'extension' => $extensions[$mime]] : null;
    }
}
