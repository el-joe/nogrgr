<?php

namespace App\Shared\Media;

/**
 * Path of a sized copy written by ImageOptimizer: `a/b/name.avif` + `card` =>
 * `a/b/name-card.avif`. Only AVIF mains produced by the optimizer have copies, so any
 * other path (not converted yet, SVG, external URL) is returned unchanged; callers can
 * always ask for a size without touching the disk.
 */
final class ImageVariant
{
    public static function path(?string $path, string $size): ?string
    {
        if ($path === null || $path === '' || ! str_ends_with(strtolower($path), '.avif')) {
            return $path;
        }

        return substr($path, 0, -5).'-'.$size.'.avif';
    }

    /**
     * Same for a full URL (query strings kept).
     */
    public static function url(?string $url, string $size): ?string
    {
        if ($url === null || $url === '') {
            return $url;
        }

        $query = '';
        $position = strpos($url, '?');

        if ($position !== false) {
            $query = substr($url, $position);
            $url = substr($url, 0, $position);
        }

        return self::path($url, $size).$query;
    }

    /**
     * Fallback copy in another format, path or URL (query kept): `og` JPEG for link
     * previews (Product / BlogCover / Banner), `email` PNG for logos (Logo).
     */
    public static function fallback(?string $path, string $name, ImageFormat $format): ?string
    {
        if ($path === null || $path === '') {
            return $path;
        }

        $query = '';
        $position = strpos($path, '?');

        if ($position !== false) {
            $query = substr($path, $position);
            $path = substr($path, 0, $position);
        }

        if (! str_ends_with(strtolower($path), '.avif')) {
            return $path.$query;
        }

        return substr($path, 0, -5).'-'.$name.'.'.$format->extension().$query;
    }

    /**
     * URL safe for crawlers / mail clients that cannot read AVIF: a logo maps to its
     * PNG `-email` copy, anything else to its JPEG `-og` copy.
     */
    public static function shareable(?string $url, bool $logo = false): ?string
    {
        return $logo
            ? self::fallback($url, 'email', ImageFormat::Png)
            : self::fallback($url, 'og', ImageFormat::Jpeg);
    }

    /**
     * `srcset` of a product card photo given its `card` copy URL (600 px box): the `thumb`
     * copy (240) and the card copy, so small / 1x card slots download the 240 px file. Null
     * when the URL is not an optimizer `-card.avif` copy (external, SVG, not converted).
     */
    public static function cardSrcset(?string $cardUrl): ?string
    {
        if ($cardUrl === null || $cardUrl === '') {
            return null;
        }

        $query = '';
        $position = strpos($cardUrl, '?');
        $path = $cardUrl;

        if ($position !== false) {
            $query = substr($cardUrl, $position);
            $path = substr($cardUrl, 0, $position);
        }

        if (! str_ends_with(strtolower($path), '-card.avif')) {
            return null;
        }

        $thumb = substr($path, 0, -strlen('-card.avif')).'-thumb.avif'.$query;

        return $thumb.' 240w, '.$cardUrl.' 600w';
    }
}
