{{--
    Vendor "Share" modal body (VEN-010d; approved design 348:13082 — 348:13700 / dark 348:13701 /
    ar 348:16676 / phone 348:16050, copied 348:14814, disabled 348:15442; decision #218).
    Product preview (customer price in the cheapest selling country, store domain, Live chip),
    the message (latest saved AI social caption of that language, else the summary — editable,
    Regenerate writes a new caption through the social posts tool, Copy), the storefront share
    targets (the same set and the same builder as the storefront modal, #211: WhatsApp,
    Facebook, X, Telegram, Messenger (touch only), Pinterest, LinkedIn, Snapchat, Email, SMS +
    Copy link + QR code), the canonical link field (language chips, "Add tracking" switch =
    utm_source=vendor_share&utm_medium=share&utm_campaign=product_share) and the QR for print
    (generated in the browser, 512 / 1024 / 2048 px, PNG / SVG download, print label).
    A hidden / unavailable product cannot be shared: banner + Activate product, targets dimmed.
    Behaviour: product-actions/share.js + vendored qrcodegen. Data: $product, $share.
--}}
@php
    $live = $share['live'];
    $message = $share['messages'][$share['locale']] ?? ['text' => '', 'ai' => false];
    $prefix = $product->isOwn() ? 'catalog.own-products.' : 'catalog.products.';
    $canManage = (bool) auth('vendor')->user()?->can('update', $product);
    $captionReason = $share['caption_unavailable'] ?? ($canManage ? null : __('ai::actions.share.no_permission'));
    $tileIcon = ['whatsapp' => 'sh-whatsapp', 'facebook' => 'sh-facebook', 'x' => 'sh-x', 'telegram' => 'sh-telegram', 'messenger' => 'sh-messenger', 'pinterest' => 'sh-pinterest', 'linkedin' => 'sh-linkedin', 'snapchat' => 'sh-snapchat', 'email' => 'sh-email', 'sms' => 'sh-sms'];
@endphp
<div class="pa-root" data-pa-share
    data-modal-title="{{ __('ai::actions.share.title') }}"
    data-modal-subtitle="{{ __('ai::actions.share.subtitle') }}"
    data-links-url="{{ vendor_route($prefix.'actions.share.links', ['product' => $product->id]) }}"
    data-social-url="{{ $canManage ? vendor_route($prefix.'ai-social', ['product' => $product->id]) : '' }}"
    data-social-index="{{ $canManage ? vendor_route($prefix.'ai-social.index', ['product' => $product->id]) : '' }}"
    data-messages="{{ json_encode($share['messages'], JSON_UNESCAPED_UNICODE) }}"
    data-locale="{{ $share['locale'] }}"
    data-product-name="{{ $share['name'] }}"
    data-product-price="{{ $share['price'] }}"
    data-store-domain="{{ $share['domain'] }}"
    @unless ($live) data-locked @endunless>
    <div class="grid gap-5" data-pa-panel="main">
        @unless ($live)
            <div class="pa-banner" data-tone="warning" role="note">
                <x-ui::icon name="alert-triangle" :size="20" class="pa-banner-icon" />
                <div class="grid min-w-0 flex-1 gap-0.5">
                    <p class="pa-banner-title">{{ __('ai::actions.share.disabled_title') }}</p>
                    <p class="pa-banner-text" data-ai-unavailable-reason>{{ $share['reason'] }}</p>
                </div>
                @if ($share['can_activate'])
                    <button type="button" class="pa-outline-btn pa-outline-btn-sm shrink-0" data-share-activate data-url="{{ $share['activate_url'] }}">{{ __('ai::actions.share.activate') }}</button>
                @endif
            </div>
        @endunless

        <div class="pa-share">
            <div class="grid content-start gap-5">
                <div class="pa-product pa-share-product">
                    <span class="pa-product-thumb">
                        @if ($share['image'])
                            <img src="{{ $share['image'] }}" alt="" width="56" height="56" loading="lazy" decoding="async">
                        @else
                            <x-ui::icon name="image" :size="22" />
                        @endif
                    </span>
                    <span class="grid min-w-0 flex-1 gap-0.5">
                        <span class="pa-product-name">{{ $share['name'] }}</span>
                        <span class="pa-product-meta">
                            @if ($share['price'])<bdi dir="ltr">{{ $share['price'] }}</bdi>@if ($share['country']) {{ __('ai::actions.share.in_country', ['country' => $share['country']]) }}@endif ·@endif
                            <bdi dir="ltr">{{ $share['domain'] }}</bdi>
                        </span>
                    </span>
                    <span class="pa-chip" data-tone="{{ $live ? 'success' : 'neutral' }}">{{ $live ? __('ai::actions.share.live') : __('ai::actions.share.not_live') }}</span>
                </div>

                <div class="pa-share-message">
                    <div class="flex flex-wrap items-center gap-2">
                        <label for="pa-share-message" class="pa-label">{{ __('ai::actions.share.message') }}</label>
                        <span class="pa-chip" data-tone="info" @unless ($message['ai']) hidden @endunless data-message-ai>{{ __('ai::actions.share.ai_caption') }}</span>
                        <span class="ms-auto flex gap-4">
                            <button type="button" class="pa-link-btn" @disabled($captionReason !== null) @if ($captionReason) title="{{ $captionReason }}" @endif data-message-regenerate><span data-regenerate-label>{{ __('ai::actions.share.regenerate') }}</span></button>
                            <button type="button" class="pa-link-btn" data-message-copy>{{ __('ai::actions.share.copy') }}</button>
                        </span>
                    </div>
                    <div class="relative">
                        <textarea id="pa-share-message" dir="auto" class="ui-control pa-share-textarea" rows="3" maxlength="2000" data-share-message>{{ $message['text'] }}</textarea>
                        <span class="pa-share-spinner" hidden data-message-spinner><x-ui::spinner :size="20" /></span>
                    </div>
                </div>

                <div class="grid gap-3">
                    <p class="pa-label">{{ __('ai::actions.share.via') }}</p>
                    <ul class="pa-share-grid" role="list" @unless ($live) data-dimmed @endunless>
                        @foreach ($share['links']['targets'] as $network => $href)
                            <li @if ($network === 'messenger') data-share-touch hidden @endif>
                                <a class="pa-share-target" href="{{ $live ? $href : '#' }}" data-share-target="{{ $network }}" @if (str_starts_with($href, 'https://')) target="_blank" rel="noopener noreferrer" @endif @unless ($live) aria-disabled="true" tabindex="-1" @endunless aria-label="{{ __('ai::actions.share.on', ['network' => __('ai::actions.share.networks.'.$network)]) }}">
                                    <span class="pa-share-icon" data-network="{{ $network }}"><x-ui::icon :name="$tileIcon[$network]" :size="24" /></span>
                                    <span class="pa-share-label">{{ __('ai::actions.share.networks.'.$network) }}</span>
                                </a>
                            </li>
                        @endforeach
                        <li>
                            <button type="button" class="pa-share-target" @disabled(! $live) data-share-copy-tile>
                                <span class="pa-share-icon" data-network="copy"><x-ui::icon name="link" :size="24" /></span>
                                <span class="pa-share-label">{{ __('ai::actions.share.copy_link') }}</span>
                            </button>
                        </li>
                        <li>
                            <button type="button" class="pa-share-target" @disabled(! $live) data-share-qr-tile>
                                <span class="pa-share-icon" data-network="qr"><x-ui::icon name="aia-qr" :size="24" /></span>
                                <span class="pa-share-label">{{ __('ai::actions.share.qr') }}</span>
                            </button>
                        </li>
                        <li data-share-more hidden>
                            <button type="button" class="pa-share-target" @disabled(! $live) data-share-native>
                                <span class="pa-share-icon" data-network="more"><x-ui::icon name="sh-more" :size="24" /></span>
                                <span class="pa-share-label">{{ __('ai::actions.share.more') }}</span>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="grid content-start gap-4">
                <div class="grid gap-2">
                    <label for="pa-share-url" class="pa-label">{{ __('ai::actions.share.or_copy') }}</label>
                    <div class="pa-share-field" data-share-field>
                        <x-ui::icon name="link" :size="20" class="shrink-0 text-ink-muted" />
                        <input id="pa-share-url" class="pa-share-url" type="text" value="{{ $share['links']['url'] }}" readonly dir="ltr" data-share-url>
                        <button type="button" class="pa-share-copy" @disabled(! $live) data-share-copy data-label="{{ __('ai::actions.share.copy_link') }}" data-copied="{{ __('ai::actions.share.copied') }}">
                            <x-ui::icon name="copy" :size="18" data-copy-icon /><x-ui::icon name="check" :size="18" hidden data-check-icon /><span data-copy-label>{{ __('ai::actions.share.copy_link') }}</span>
                        </button>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="pa-label-soft me-1">{{ __('ai::actions.share.link_language') }}</span>
                    @foreach ($share['languages'] as $code => $name)
                        <button type="button" class="pa-chip-toggle pa-chip-toggle-sm" aria-pressed="{{ $code === $share['locale'] ? 'true' : 'false' }}" data-share-locale="{{ $code }}" title="{{ $name }}">{{ strtoupper($code) }}</button>
                    @endforeach
                </div>
                <x-ui::switch name="tracking" :label="__('ai::actions.share.tracking')" :checked="true" data-share-tracking />

                <div class="pa-qr" id="pa-share-qr" data-share-qr>
                    <div class="pa-qr-box"><canvas width="168" height="168" data-qr-canvas aria-label="{{ __('ai::actions.share.qr_alt') }}" role="img"></canvas></div>
                    <h3 class="pa-h3">{{ __('ai::actions.share.qr_title') }}</h3>
                    <p class="pa-muted">{{ __('ai::actions.share.qr_text') }}</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="pa-label-soft me-1">{{ __('ai::actions.share.size') }}</span>
                        @foreach ([512, 1024, 2048] as $size)
                            <button type="button" class="pa-chip-toggle pa-chip-toggle-sm" aria-pressed="{{ $size === 1024 ? 'true' : 'false' }}" data-qr-size="{{ $size }}" dir="ltr">{{ $size }} px</button>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="pa-primary-btn pa-primary-btn-sm" @disabled(! $live) data-qr-png><x-ui::icon name="download" :size="20" />{{ __('ai::actions.share.download_png') }}</button>
                        <button type="button" class="pa-outline-btn pa-outline-btn-sm" @disabled(! $live) data-qr-svg><x-ui::icon name="download" :size="20" />{{ __('ai::actions.share.download_svg') }}</button>
                        <button type="button" class="pa-outline-btn pa-outline-btn-sm" @disabled(! $live) data-qr-print><x-ui::icon name="printer" :size="20" />{{ __('ai::actions.share.print_label') }}</button>
                    </div>
                </div>
            </div>
        </div>
        <span hidden data-share-texts
            data-copied="{{ __('ai::actions.share.toast') }}"
            data-copy-failed="{{ __('ai::actions.copy_failed') }}"
            data-message-copied="{{ __('ai::actions.copied') }}"
            data-regenerating="{{ __('ai::actions.share.regenerating') }}"
            data-caption-failed="{{ __('ai::actions.share.caption_failed') }}"
            data-activated="{{ __('ai::actions.share.activated') }}"></span>
    </div>

    <template data-modal-note>{{ __('ai::actions.share.footer_note') }}</template>
    <template data-modal-footer>
        <x-ui::button variant="secondary" data-overlay-close>{{ __('ai::actions.close') }}</x-ui::button>
    </template>
</div>
