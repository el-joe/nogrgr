<?php

namespace App\Modules\Storefront\Support;

/**
 * The one builder of product share links (decision #211, reused by the vendor Share modal of
 * decision #218): the network web intents / app links around a product URL. Callers pass the
 * tracked URL per network (`$link(network)`) — the storefront tags each network
 * (`utm_source=<network>`), the vendor panel tags them all `vendor_share` — the title (email
 * subject, Pinterest description) and the message that goes with the link.
 *
 *   ShareLinks::targets(fn (string $network): string => ShareLinks::tracked($url, $locale, $network), $title, $message, $media)
 */
final class ShareLinks
{
    /** Order of the share grid (Figma 322:10147). */
    public const NETWORKS = ['whatsapp', 'facebook', 'x', 'telegram', 'messenger', 'pinterest', 'linkedin', 'snapchat', 'email', 'sms'];

    /**
     * The product URL + ?lang + the campaign tags (`utm_medium=share&utm_campaign=product_share`);
     * a null source leaves the tracking out (vendor "Add tracking" switch off).
     */
    public static function tracked(string $url, string $locale, ?string $source): string
    {
        $params = ['lang' => $locale];

        if ($source !== null) {
            $params += ['utm_source' => $source, 'utm_medium' => 'share', 'utm_campaign' => 'product_share'];
        }

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * network => share href. Messenger is the touch-only app link (the web send dialog needs a
     * Facebook app id); SMS is the Android / RFC 5724 form (core/share.js swaps "?" for "&" on iOS).
     *
     * @param  callable(string): string  $link
     * @return array<string, string>
     */
    public static function targets(callable $link, string $title, ?string $message = null, ?string $media = null): array
    {
        $e = static fn (string $value): string => rawurlencode($value);
        $message = $message !== null && trim($message) !== '' ? trim($message) : $title;

        return [
            'whatsapp' => 'https://wa.me/?text='.$e($message.' '.$link('whatsapp')),
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?u='.$e($link('facebook')),
            'x' => 'https://x.com/intent/post?url='.$e($link('x')).'&text='.$e($message),
            'telegram' => 'https://t.me/share/url?url='.$e($link('telegram')).'&text='.$e($message),
            'messenger' => 'fb-messenger://share/?link='.$e($link('messenger')),
            'pinterest' => 'https://www.pinterest.com/pin/create/button/?url='.$e($link('pinterest')).($media ? '&media='.$e($media) : '').'&description='.$e($message),
            'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url='.$e($link('linkedin')),
            // Snap's documented Share Sheet link (developers.snap.com, "Share link to Snapchat").
            'snapchat' => 'https://www.snapchat.com/share?link='.$e($link('snapchat')),
            'email' => 'mailto:?subject='.$e($title).'&body='.$e($message."\n".$link('email')),
            'sms' => 'sms:?body='.$e($message.' '.$link('sms')),
        ];
    }
}
