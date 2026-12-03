{{--
    Product share modal (Figma "Share modal — storefront" 322:10147; Ecommet 325:10160 / m 325:10406,
    Elora 326:10486 / m 326:10732, Souqify 326:12532 / m 326:12778; spec 327:11131; decision #211).
    Rendered once per product page; every [data-share-open] trigger opens it. A centred 600 px
    dialog from 640 px up, a bottom sheet with a drag handle below (motion/sheet.js: Esc, scrim,
    close, focus trap, focus return, scroll lock). Share links are built here on the store's
    canonical product URL (#191 / #192) + ?lang + utm; core/share.js only adapts the
    device-specific ones (Messenger app link, iOS SMS separator, "More…" = navigator.share) and copies.
    <x-sf::share-modal :page="$page" family="elora" />
--}}
@props(['page', 'family'])
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\ProductPageData $page */
    $canonical = \App\Modules\Storefront\Support\StoreCanonicalUrl::to($page->url);
    $locale = app()->getLocale();
    $link = static function (string $source) use ($canonical, $locale): string {
        $query = http_build_query(['lang' => $locale, 'utm_source' => $source, 'utm_medium' => 'share', 'utm_campaign' => 'product_share'], '', '&', PHP_QUERY_RFC3986);

        return $canonical.(str_contains($canonical, '?') ? '&' : '?').$query;
    };
    $title = $page->name;
    $e = static fn (string $value): string => rawurlencode($value);
    $image = $page->images[0] ?? null;
    $media = $image !== null ? \App\Modules\Storefront\Services\Seo\StorefrontSeo::canonicalAsset(\App\Shared\Media\ImageVariant::shareable($image)) : null;
    // Brand tiles keep their brand colour in every theme; Email = ink, SMS = accent (spec 327:11131 section 4).
    $targets = [
        'whatsapp' => 'https://wa.me/?text='.$e($title.' '.$link('whatsapp')),
        'facebook' => 'https://www.facebook.com/sharer/sharer.php?u='.$e($link('facebook')),
        'x' => 'https://x.com/intent/post?url='.$e($link('x')).'&text='.$e($title),
        'telegram' => 'https://t.me/share/url?url='.$e($link('telegram')).'&text='.$e($title),
        // App link: only offered on touch devices (share.js); the web send dialog needs a Facebook app id.
        'messenger' => 'fb-messenger://share/?link='.$e($link('messenger')),
        'pinterest' => 'https://www.pinterest.com/pin/create/button/?url='.$e($link('pinterest')).($media ? '&media='.$e($media) : '').'&description='.$e($title),
        'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url='.$e($link('linkedin')),
        // Snap's documented Share Sheet link (developers.snap.com, "Share link to Snapchat").
        'snapchat' => 'https://www.snapchat.com/share?link='.$e($link('snapchat')),
        'email' => 'mailto:?subject='.$e($title).'&body='.$e($title."\n".$link('email')),
        // Android / RFC 5724 form; share.js swaps "?" for "&" on iOS.
        'sms' => 'sms:?body='.$e($title.' '.$link('sms')),
    ];
    $copyUrl = $link('copy_link');
@endphp
<div class="mo-sheet sf-share" id="sf-share" data-sheet data-share-modal data-family="{{ $family }}" role="dialog" aria-modal="true" aria-labelledby="sf-share-title" hidden
     data-share-native="{{ json_encode(['title' => $title, 'url' => $link('native_share')], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}">
    <div class="mo-sheet-scrim sf-share-scrim" data-sheet-close></div>
    <div class="mo-sheet-panel sf-share-panel">
        <div class="sf-share-handle" data-sheet-handle aria-hidden="true"><span></span></div>
        <div class="sf-share-head">
            <h2 id="sf-share-title" class="sf-share-title">{{ __st('share.title') }}</h2>
            <button type="button" class="sf-share-close" data-sheet-close data-autofocus aria-label="{{ __st('share.close') }}"><x-ui::icon name="sh-close" :size="20" /></button>
        </div>

        <div class="sf-share-product">
            <span class="sf-share-thumb">
                @if ($image)
                    <img src="{{ $image }}" alt="" width="72" height="72" loading="lazy" decoding="async">
                @endif
            </span>
            <span class="sf-share-info">
                <span class="sf-share-name">{{ $title }}</span>
                <span class="sf-share-price">
                    <bdi class="sf-share-now">{{ $page->price }}</bdi>
                    @if ($page->compare)
                        <s class="sf-share-was"><bdi>{{ $page->compare }}</bdi></s>
                    @endif
                </span>
            </span>
        </div>

        <p class="sf-share-via">{{ __st('share.via') }}</p>
        <ul class="sf-share-grid" role="list">
            @foreach ($targets as $network => $href)
                <li @if ($network === 'messenger') data-share-touch hidden @endif>
                    <a class="sf-share-target" href="{{ $href }}" data-share-target="{{ $network }}" @if (str_starts_with($href, 'https://')) target="_blank" rel="noopener noreferrer" @endif aria-label="{{ __st('share.on', ['network' => __st('share.'.$network)]) }}">
                        <span class="sf-share-icon sf-share-icon-{{ $network }}"><x-ui::icon :name="'sh-'.$network" :size="26" /></span>
                        <span class="sf-share-label">{{ __st('share.'.$network) }}</span>
                    </a>
                </li>
            @endforeach
            <li data-share-more hidden>
                <button type="button" class="sf-share-target" data-share-native-open aria-label="{{ __st('share.more_label') }}">
                    <span class="sf-share-icon sf-share-icon-more"><x-ui::icon name="sh-more" :size="26" /></span>
                    <span class="sf-share-label">{{ __st('share.more') }}</span>
                </button>
            </li>
        </ul>

        <div class="sf-share-divider"><span>{{ __st('share.or_copy') }}</span></div>
        <div class="sf-share-field" data-share-field>
            <x-ui::icon name="sh-link" :size="20" class="sf-share-field-icon" />
            <label for="sf-share-url" class="sr-only">{{ __st('share.link_label') }}</label>
            <input id="sf-share-url" class="sf-share-url" type="text" value="{{ $copyUrl }}" readonly dir="ltr" data-share-url>
            <button type="button" class="sf-share-copy" data-share-copy data-copied-label="{{ __st('share.copied') }}" data-failed-label="{{ __st('share.copy_failed') }}" data-toast-label="{{ __st('share.toast') }}">
                <x-ui::icon name="sh-copy" :size="18" class="sf-share-copy-icon" />
                <x-ui::icon name="sh-check" :size="18" class="sf-share-check-icon" />
                <span data-share-copy-label>{{ __st('share.copy') }}</span>
            </button>
        </div>
    </div>
    <div class="sf-share-toast" role="status" aria-live="polite" data-share-toast>
        <span class="sf-share-toast-badge" aria-hidden="true"><x-ui::icon name="sh-check-sm" :size="14" /></span>
        <span data-share-toast-text></span>
    </div>
</div>
