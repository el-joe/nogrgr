# Elora Breeze (elora-5) home — motion spec

Layered on top of Figma 1:28050 / m 1:25467 (the frames carry no keyframes, `get_metadata` shows no `hasMotion`), following `07-motion-guidelines.md`. Tokens: fast 150 ms, base 280 ms, slow 600 ms, `--ease-out` cubic-bezier(.22,1,.36,1), stagger 60 ms. Everything animates `transform` / `opacity` only and is static under `prefers-reduced-motion`. Swipe = touch on phones and tablets, mouse drag + trackpad (`mousewheel forceToAxis`) + arrow keys on desktop (Swiper `rail`, `core/motion/rail.js`); RTL mirrors direction (slides, arrows, slanted category block, hero fade).

| Section | Trigger | Motion | Duration / easing | Distance / stagger | Hover / interaction | Slider |
|---|---|---|---|---|---|---|
| Hero | load | Ken-Burns on the banner image, copy fades in | 6 s zoom (hero.js) | parallax <= 6% | CTA press scale .97 | cross-fade, autoplay 6 s with progress line, pauses on hover / touch / off-screen, vertical pager at the end edge (active dot grows 9.9 -> 29.6 px), swipe + drag |
| Trust strip | in view | fade | base | - | pauses on hover / touch / focus | static + centred while the four items fit (desktop), otherwise infinite marquee 40 px/s, draggable (`data-marquee fit=static`) |
| Categories | in view | pills fade-up | base, ease-out | 20-40 px, 60 ms stagger | pill lifts 3 px + shadow | free-mode rail, snap, rubber band; slides auto width; touch + mouse drag on phone, tablet and desktop |
| Flash Sale | in view | head / rail / footer fade-up | base | 24 px | tiles lift 4 px, photo cross-fade to 2nd image, heart burst; "Explore all" fills white; arrow nudges 3 px | v2: square photo (1:1, image fills 100% x 100%). desktop / tablet: one tile per slide; phone: columns of two (2 x 2 grid), drag / swipe; the arrow beside the countdown slides one step (dims at the end); countdown boxes tick via countdown.js |
| New In | in view | columns fade-up | base | 24 px, 60 ms stagger | card lift, cart morph (spinner -> check) + fly-to-cart, heart burst | v2: paged swipe rail (Swiper, 1 page per view, touch + mouse drag, RTL): a page = 2 columns of 3 wide cards (desktop 652 px columns / 190 px cards; tablet 370 / 170) or, on phones, 2 columns of 2 vertical cards (166.5 px); no horizontal page overflow; pages fade-up |
| Trending Now | in view | cards slide from the start side | base | 24 px | card lift 4 px + shadow, add-to-cart morph + fly-to-cart | rail, drag / swipe |
| Shop by Category | in view | title fades, tiles fade-up | base | 60 ms stagger | photo scales 1.05 (slow), "Shop" pill inverts, "Explore all" fills | rail, drag / swipe |
| Best Seller | in view | groups fade-up | base | 24 px | card lift 4 px, add-to-cart morph + fly-to-cart | rail of groups of two cards (second stepped down 54 px; phone: stacked columns, every second one stepped 28.7 px) |
| Recommended | in view | cards fade-up | base | 60 ms stagger | as New In | Bloom CSS grid paged on scroll (home.tab fragments, auto "See more") |

Micro-interactions shared with the other cards: add-to-cart spinner -> check + fly-to-cart arc, favourite heart burst, badge shimmer on the "N% Sold" tag and the "-N%" flash tag, press scale 0.97 on every pill.
