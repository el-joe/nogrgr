{{--
    Product AI tools modals of a product page (decision #185).
    VEN-010b "Fetch AI price data": market country → saved result with its age (min ·
    median · max in USD, your price, suggested price, cited sources with links, what was
    left out) and an explicit "Fetch" / "Fetch again" that queues a job; the modal shows the
    job's progress by polling and every state: none yet, queued / running, ready, nothing
    reliable found, failed (try again), provider unavailable (button disabled with the
    reason), monthly limit reached. The price is a suggestion only — "Use" fills the price
    field of the own-product form or copies it; nothing is saved by the tool.
    VEN-010c AI social posts: see below. panels/vendor/ai-tools.js drives both.
    Data (view composer): $product, $aiTools {countries, languages, platforms, quota, price, social, open}.
--}}
@php($aiTools ??= null)
@if ($aiTools !== null)
    @php($quotaText = $aiTools['quota']['label'])

    {{-- VEN-010b Fetch AI price data --}}
    <x-ui::modal id="product-ai-price-modal" :title="__('ai::tools.price_finder.title')" :subtitle="__('ai::tools.price_finder.subtitle')" size="lg">
        <div class="grid gap-5" data-ai-price data-url="{{ $aiTools['price']['url'] }}" data-poll-ms="3000" @if ($aiTools['open'] === 'price') data-ai-autoload @endif
            data-text-fetch="{{ __('ai::tools.price_finder.fetch') }}"
            data-text-again="{{ __('ai::tools.price_finder.again') }}"
            data-text-use="{{ __('ai::tools.price_finder.use', ['price' => '__PRICE__']) }}"
            data-text-copied="{{ __('ai::tools.price_finder.copied', ['price' => '__PRICE__']) }}"
            data-text-age="{{ __('ai::tools.price_finder.fetched', ['age' => '__AGE__']) }}"
            data-text-sample="{{ __('ai::tools.price_finder.sample', ['count' => '__COUNT__']) }}"
            data-text-searched="{{ __('ai::tools.price_finder.searched', ['query' => '__QUERY__']) }}"
            data-text-confidence="{{ __('ai::tools.price_finder.confidence', ['percent' => '__PERCENT__']) }}"
            data-text-in-stock="{{ __('ai::tools.price_finder.in_stock') }}"
            data-text-out-of-stock="{{ __('ai::tools.price_finder.out_of_stock') }}"
            data-text-generic="{{ __('ai::tools.errors.generic') }}">
            <div class="max-w-sm">
                <x-ui::select name="ai_price_country" :label="__('ai::tools.price_finder.country')" :options="$aiTools['countries']" :selected="array_key_first($aiTools['countries'])" :search="count($aiTools['countries']) > 8" data-ai-price-country />
            </div>

            <div class="grid gap-2" data-ai-state="loading" aria-live="polite">
                <x-ui::skeleton class="h-16" /><x-ui::skeleton class="h-10" /><x-ui::skeleton class="h-10" />
            </div>

            <div hidden data-ai-state="none">
                <x-ui::empty-state icon="tag" compact :title="__('ai::tools.price_finder.none_title')" :description="__('ai::tools.price_finder.none_body')" />
            </div>

            <div class="grid gap-3 rounded-card bg-info-bg p-4" hidden data-ai-state="progress" role="status" aria-live="polite">
                <div class="flex items-center justify-between gap-3 text-sm text-ink">
                    <span class="font-medium" data-ai-stage></span>
                    <span class="tabular-nums text-ink-secondary" dir="ltr" data-ai-percent></span>
                </div>
                <progress class="h-2 w-full appearance-none overflow-hidden rounded-full bg-subtle [&::-moz-progress-bar]:rounded-full [&::-moz-progress-bar]:bg-primary [&::-webkit-progress-bar]:bg-subtle [&::-webkit-progress-value]:rounded-full [&::-webkit-progress-value]:bg-primary" max="100" value="5" data-ai-progress></progress>
                <p class="text-xs text-ink-secondary">{{ __('ai::tools.price_finder.progress_hint') }}</p>
            </div>

            <div class="flex items-start gap-3 rounded-card bg-danger-bg p-4" hidden data-ai-state="failed" role="alert">
                <x-ui::icon name="alert-triangle" :size="18" class="mt-0.5 shrink-0 text-danger" />
                <div class="grid gap-1">
                    <p class="text-sm font-semibold text-ink">{{ __('ai::tools.price_finder.failed_title') }}</p>
                    <p class="text-sm text-ink-secondary" data-ai-error></p>
                </div>
            </div>

            <div class="grid gap-5" hidden data-ai-result>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-secondary">
                    <span class="inline-flex items-center gap-1.5"><x-ui::icon name="clock" :size="14" /><span data-ai-age></span></span>
                    <span class="rounded-full bg-warning-bg px-2 py-0.5 font-medium text-warning" hidden data-ai-stale>{{ __('ai::tools.price_finder.stale') }}</span>
                    <span data-ai-sample></span>
                </div>

                <div hidden data-ai-result-empty>
                    <x-ui::empty-state icon="search" compact :title="__('ai::tools.price_finder.empty_title')" :description="__('ai::tools.price_finder.empty')" />
                </div>

                <div class="grid gap-5" data-ai-result-body>
                    <dl class="grid grid-cols-3 gap-3 rounded-card border border-line p-4">
                        <div><dt class="text-xs text-ink-muted">{{ __('ai::tools.price_finder.min') }}</dt><dd class="text-lg font-bold text-ink sm:text-xl" dir="ltr" data-ai-stat="min"></dd></div>
                        <div><dt class="text-xs text-ink-muted">{{ __('ai::tools.price_finder.median') }}</dt><dd class="text-lg font-bold text-ink sm:text-xl" dir="ltr" data-ai-stat="median"></dd></div>
                        <div><dt class="text-xs text-ink-muted">{{ __('ai::tools.price_finder.max') }}</dt><dd class="text-lg font-bold text-ink sm:text-xl" dir="ltr" data-ai-stat="max"></dd></div>
                    </dl>
                    <dl class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-card bg-subtle p-4"><dt class="text-xs text-ink-muted">{{ __('ai::tools.price_finder.own_price') }}</dt><dd class="text-base font-semibold text-ink" dir="ltr" data-ai-stat="own_price"></dd></div>
                        <div class="rounded-card bg-primary-subtle p-4"><dt class="text-xs text-ink-muted">{{ __('ai::tools.price_finder.suggested') }}</dt><dd class="text-base font-semibold text-ink" dir="ltr" data-ai-stat="suggested"></dd><dd class="mt-1 text-xs text-ink-secondary" data-ai-basis></dd></div>
                    </dl>
                    <div>
                        <p class="mb-2 text-sm font-medium text-ink">{{ __('ai::tools.price_finder.sources') }}</p>
                        <ul class="divide-y divide-line rounded-card border border-line" data-ai-sources></ul>
                    </div>
                </div>
                <p class="text-xs text-ink-muted" hidden data-ai-rejected></p>
                <p class="text-xs text-ink-muted" data-ai-searched></p>
                <p class="rounded-control bg-subtle px-3 py-2 text-xs text-ink-secondary">{{ __('ai::tools.price_finder.disclaimer') }}</p>
            </div>
            <template data-ai-source>
                <li class="flex items-start gap-3 p-3">
                    <span class="grid size-8 shrink-0 place-items-center rounded-control bg-subtle text-ink-secondary"><x-ui::icon name="link" :size="16" /></span>
                    <a class="group min-w-0 flex-1" target="_blank" rel="noopener noreferrer nofollow" data-source-link>
                        <span class="block truncate text-sm font-medium text-ink group-hover:underline" data-source-name></span>
                        <span class="block truncate text-xs text-ink-muted" data-source-title></span>
                        <span class="mt-1 flex flex-wrap gap-x-2 gap-y-0.5 text-xs text-ink-secondary" data-source-meta></span>
                    </a>
                    <span class="grid shrink-0 justify-items-end text-end">
                        <span class="text-sm font-semibold text-ink" dir="ltr" data-source-price></span>
                        <span class="text-xs text-ink-muted" dir="ltr" data-source-original></span>
                    </span>
                </li>
            </template>

            @include('ai::vendor.product-tools._limit')
            @if ($aiTools['price']['unavailable'])
                @include('ai::partials.unavailable', ['reason' => $aiTools['price']['unavailable']])
            @endif
            <p class="text-xs text-ink-muted" data-ai-quota>{{ $quotaText }}</p>
        </div>
        <x-slot:footer>
            <x-ui::button variant="secondary" data-overlay-close>{{ __('ai::tools.price_finder.close') }}</x-ui::button>
            <x-ui::button variant="secondary" icon="check" hidden data-ai-price-use></x-ui::button>
            @if ($aiTools['price']['unavailable'])
                <x-ui::button icon="search" disabled :title="$aiTools['price']['unavailable']" data-ai-unavailable>{{ __('ai::tools.price_finder.fetch') }}</x-ui::button>
            @else
                <x-ui::button icon="search" data-ai-price-fetch>{{ __('ai::tools.price_finder.fetch') }}</x-ui::button>
            @endif
        </x-slot:footer>
    </x-ui::modal>

    {{--
        VEN-010c Generate social media posts: pick platforms + store languages (+ optional AI
        image) → Generate queues a job; the posts are SAVED for the product and listed below
        — each one editable (Save), copyable, regenerable and deletable, with the image to
        download. States: none yet, queued / running, ready, failed, provider unavailable
        (Generate disabled with the reason), monthly limit reached.
    --}}
    <x-ui::modal id="product-ai-social-modal" :title="__('ai::tools.social.title')" :subtitle="__('ai::tools.social.subtitle')" size="lg">
        <div class="grid gap-5" data-ai-social data-url="{{ $aiTools['social']['url'] }}" data-poll-ms="3000" @if ($aiTools['open'] === 'social') data-ai-autoload @endif
            data-text-copied="{{ __('ai::tools.social.copied') }}"
            data-text-pick="{{ __('ai::tools.social.pick') }}"
            data-text-working="{{ __('ai::tools.social.generating') }}"
            data-text-age="{{ __('ai::tools.social.generated', ['age' => '__AGE__']) }}"
            data-text-ai-image="{{ __('ai::tools.social.ai_image') }}"
            data-text-product-image="{{ __('ai::tools.social.image') }}"
            data-text-delete="{{ __('ai::tools.social.delete_confirm') }}"
            data-text-generic="{{ __('ai::tools.errors.generic') }}">
            <form class="grid gap-4 rounded-card border border-line p-4" data-ai-social-form novalidate>
                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium text-ink">{{ __('ai::tools.social.platform') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($aiTools['platforms'] as $value => $label)
                            <label class="inline-flex h-9 cursor-pointer items-center rounded-full bg-subtle px-4 text-sm font-medium text-ink transition-colors focus-within:ring-2 focus-within:ring-focus has-checked:bg-inverse has-checked:text-on-inverse">
                                <input type="checkbox" name="platforms[]" value="{{ $value }}" class="sr-only" @checked($loop->index < 2) data-ai-social-platform>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium text-ink">{{ __('ai::tools.social.language') }}</legend>
                    <div class="flex flex-wrap gap-x-6 gap-y-3">
                        @foreach ($aiTools['languages'] as $code => $language)
                            <x-ui::checkbox name="locales[]" :value="$code" :label="$language" :checked="$code === app()->getLocale() || count($aiTools['languages']) === 1" data-ai-social-locale />
                        @endforeach
                    </div>
                </fieldset>
                <div class="grid gap-1">
                    <x-ui::switch name="with_image" :label="__('ai::tools.social.with_image')" :description="__('ai::tools.social.with_image_help')" :disabled="$aiTools['social']['image_unavailable'] !== null" data-ai-social-image-switch />
                    @if ($aiTools['social']['image_unavailable'] !== null && $aiTools['social']['unavailable'] === null)
                        @include('ai::partials.unavailable', ['reason' => $aiTools['social']['image_unavailable']])
                    @endif
                </div>
            </form>

            <div class="grid gap-2" data-ai-state="loading" aria-live="polite">
                <x-ui::skeleton class="h-28" /><x-ui::skeleton class="h-28" />
            </div>
            <div hidden data-ai-state="none">
                <x-ui::empty-state icon="sparkles" compact :title="__('ai::tools.social.none_title')" :description="__('ai::tools.social.empty')" />
            </div>
            <div class="flex items-start gap-3 rounded-card bg-danger-bg p-4" hidden data-ai-state="failed" role="alert">
                <x-ui::icon name="alert-triangle" :size="18" class="mt-0.5 shrink-0 text-danger" />
                <p class="text-sm text-ink" data-ai-error></p>
            </div>
            <div class="grid gap-4" hidden data-ai-posts aria-live="polite"></div>

            <template data-ai-post>
                <article class="grid gap-3 rounded-card border border-line p-4" data-post>
                    <header class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-ink"><span data-post-platform></span> <span class="font-normal text-ink-muted">· <span data-post-language></span></span></p>
                        <p class="text-xs text-ink-muted" data-post-age></p>
                    </header>
                    <div class="flex items-center gap-2 rounded-control bg-info-bg px-3 py-2 text-sm text-ink" hidden data-post-working role="status"><x-ui::spinner :size="16" /><span>{{ __('ai::tools.social.generating') }}</span></div>
                    <p class="rounded-control bg-danger-bg px-3 py-2 text-sm text-ink" hidden data-post-error role="alert"></p>
                    <div class="grid gap-3 sm:grid-cols-[1fr_auto]" data-post-body>
                        <div class="grid gap-1">
                            <label class="sr-only" data-post-label>{{ __('ai::tools.social.caption') }}</label>
                            <textarea class="ui-control min-h-[140px] w-full resize-y py-2.5 text-sm" rows="6" data-post-text></textarea>
                            <p class="flex justify-between gap-3 text-xs text-ink-muted"><span>{{ __('ai::tools.social.caption_hint') }}</span><span dir="ltr" data-post-count></span></p>
                        </div>
                        <div class="grid content-start justify-items-start gap-2" data-post-media>
                            <img alt="" class="size-28 rounded-card bg-subtle object-contain" loading="lazy" data-post-image>
                            <span class="text-xs text-ink-muted" data-post-image-label></span>
                            <a class="inline-flex items-center gap-1 text-xs font-medium text-ink-brand hover:underline" download data-post-download><x-ui::icon name="download" :size="14" />{{ __('ai::tools.social.download') }}</a>
                        </div>
                    </div>
                    <p class="text-xs text-warning" hidden data-post-image-error></p>
                    <footer class="flex flex-wrap justify-end gap-2" data-post-actions>
                        <x-ui::button size="sm" variant="ghost" icon="trash" data-post-delete>{{ __('ui.delete') }}</x-ui::button>
                        @if ($aiTools['social']['unavailable'] === null)
                            <x-ui::button size="sm" variant="secondary" icon="refresh" data-post-regenerate>{{ __('ai::tools.social.regenerate') }}</x-ui::button>
                        @endif
                        <x-ui::button size="sm" variant="secondary" icon="check" data-post-save>{{ __('ai::tools.social.save') }}</x-ui::button>
                        <x-ui::button size="sm" icon="copy" data-post-copy>{{ __('ai::tools.social.copy') }}</x-ui::button>
                    </footer>
                </article>
            </template>

            @include('ai::vendor.product-tools._limit')
            @if ($aiTools['social']['unavailable'])
                @include('ai::partials.unavailable', ['reason' => $aiTools['social']['unavailable']])
            @endif
            <p class="text-xs text-ink-muted" data-ai-quota>{{ $quotaText }}</p>
        </div>
        <x-slot:footer>
            <x-ui::button variant="secondary" data-overlay-close>{{ __('ai::tools.price_finder.close') }}</x-ui::button>
            @if ($aiTools['social']['unavailable'])
                <x-ui::button icon="sparkles" disabled :title="$aiTools['social']['unavailable']" data-ai-unavailable>{{ __('ai::tools.social.generate') }}</x-ui::button>
            @else
                <x-ui::button icon="sparkles" data-ai-social-generate>{{ __('ai::tools.social.generate') }}</x-ui::button>
            @endif
        </x-slot:footer>
    </x-ui::modal>
@endif

{{-- VEN-010c AI Advertising Studio (video ad wizard) for this product. --}}
@include('ai::vendor.ad-studio.modal', ['product' => $product ?? null])
