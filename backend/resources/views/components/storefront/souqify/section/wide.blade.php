{{--
    Souqify wide-card rows (v2 / v5 "New In" three rows on a band, v3 / v4 / v6 "Trending Now"
    two rows, v4 one row 2.5 / 2 / 1 per view): a swipeable rail whose slides stack $rows wide cards. v4 shows the sold bar.
--}}
@props(['cards' => [], 'section' => []])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && Route::has($section['more']) ? route($section['more']) : null;
        $band = $section['band'] ?? null;
    @endphp
    <section @class(['sq-section', 'sq-hband sq-hband-'.$band => $band]) aria-label="{{ $title }}">
        <div class="sq-hwrap">
            <x-sf::souqify.heading :title="$title" :subtitle="$section['subtitle_text'] ?? null" :more="$more" :tone="$band ? 'light' : 'dark'" class="mb-6 max-lg:mb-3" />
            {{-- compact_rows: phones / tablets stack fewer cards per slide, so they get their own rail. --}}
            @php
                $rows = (int) ($section['rows'] ?? 2);
                $rails = isset($section['compact_rows']) ? ['max-lg:hidden' => $rows, 'lg:hidden' => (int) $section['compact_rows']] : ['' => $rows];
            @endphp
            @foreach ($rails as $visibility => $stack)
                <x-sf::souqify.rail :cards="$cards" variant="wide" :class="$visibility" :rows="$stack" :progress="($section['progress'] ?? '') === '1'" :label="$title" :desktop-space="$section['gap'] ?? null" :step="($section['step'] ?? '') === '1'" :slide="$section['slide'] ?? null" :space="$section['space'] ?? 12" />
            @endforeach
        </div>
    </section>
@endif
