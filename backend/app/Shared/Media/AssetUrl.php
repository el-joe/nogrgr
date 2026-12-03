<?php

namespace App\Shared\Media;

/**
 * Host-independent asset URLs for cached data (decision #192). Store uploads are served
 * from `/tenancy/assets/…` on whichever host the store answers (sub-domain, custom
 * domain, any port / scheme), so a URL built for one request (e.g.
 * `http://elora.localhost:8001/tenancy/assets/a.avif`) must never be cached as is: the
 * cache keeps the root-relative form (`portable()`), and each request turns it back into
 * an absolute URL for its own origin (`forRequest()`) or for the store's canonical origin
 * (`absolute($value, StoreCanonicalUrl::origin())`: JSON-LD, og:image). Central uploads on
 * the app's own public disk (APP_URL/storage/…) are made relative the same way, since
 * public/ answers on every host; other hosts (S3, CDN, external images) pass through.
 */
final class AssetUrl
{
    public const TENANT_ASSETS = '/tenancy/assets/';

    /**
     * Cache form: a store asset URL (`/tenancy/assets/…`) or a URL on this app's public disk
     * (`/storage/…`) becomes root-relative (query kept); anything else is returned unchanged.
     */
    public static function portable(?string $url): ?string
    {
        if ($url === null || $url === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//[^/?\#]*(/[^\#]*)?#i', $url, $match) !== 1) {
            return $url;
        }

        $path = $match[1] ?? '';

        if (str_starts_with($path, self::TENANT_ASSETS)) {
            return $path;
        }

        // Central uploads on this app's own public disk (APP_URL/storage/…): served from public/
        // on every host, so they follow the page host too. Other hosts (S3, CDN) stay absolute.
        $publicBase = rtrim((string) config('filesystems.disks.public.url'), '/');
        $publicPath = (string) parse_url($publicBase, PHP_URL_PATH);

        return $publicBase !== '' && $publicPath !== '' && str_starts_with($url, $publicBase.'/') ? $path : $url;
    }

    /**
     * Absolute URL on `$origin` (e.g. "https://shop.example.com") for a root-relative value;
     * absolute / protocol-relative / empty values are returned unchanged.
     */
    public static function absolute(?string $value, ?string $origin): ?string
    {
        if ($value === null || $value === '' || $origin === null || $origin === '' || ! str_starts_with($value, '/') || str_starts_with($value, '//')) {
            return $value;
        }

        return rtrim($origin, '/').$value;
    }

    /**
     * Absolute URL for the host, port and scheme of the current request.
     */
    public static function forRequest(?string $value): ?string
    {
        return self::absolute($value, request()->getSchemeAndHttpHost());
    }

    /**
     * Any store asset URL rebased onto `$origin` (other URLs unchanged).
     */
    public static function rebase(?string $url, ?string $origin): ?string
    {
        return self::absolute(self::portable($url), $origin);
    }
}
