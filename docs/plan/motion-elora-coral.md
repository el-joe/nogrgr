# Elora Coral (elora-4) home — motion spec

Layered on top of Figma 1:27464 / m 1:24870 (the frames carry no keyframes, `get_metadata` shows no `hasMotion`), following `07-motion-guidelines.md`. Tokens: fast 150 ms, base 280 ms, slow 600 ms, `--ease-out` cubic-bezier(.22,1,.36,1), stagger 60 ms. Everything animates `transform` / `opacity` only and is static under `prefers-reduced-motion`. Swipe = touch on phones, mouse drag + trackpad (`mousewheel forceToAxis`) + arrow keys on desktop (Swiper `rail`, `core/motion/rail.js`); RTL mirrors direction.

| Section | Trigger | Motion | Duration / easing | Distance / stagger | Hover / interaction | Slider |
|---|---|---|---|---|---|---|
| Hero | load | Ken-Burns on the banner image, copy fades in | 6 s zoom (hero.js) | parallax <= 6% | CTA press scale .97 | autoplay 6 s with progress line, pauses on hover / touch / off-screen, pause button, dots (13.5 px, active 40 px), swipe + drag |
| Trust strip | in view | fade | base | - | pauses on hover / touch / focus | infinite marquee 40 px/s, draggable |
| Categories | in view | tiles fade-up | base, ease-out | 20-40 px, 60 ms stagger | tile fills with the accent, lifts 3 px | free-mode rail, snap, rubber band; slides auto width (phone ~3, tablet ~6, desktop ~7 visible) |
| Flash Sale | in view | head / rail / footer fade-up | base | 24 px | cards lift 4 px + shadow; Shop now lifts 2 px; prev / next arrows fade in on hover | column rail (3 cards each), drag / swipe; countdown boxes tick via countdown.js |
| New In | in view | cards fade-up | base | 60 ms stagger | image cross-fade to 2nd photo, lift, cart button, heart on hover | rail |
| Trending Now | in view | cards slide from the start side | base | 24 px | wide card lift 4 px | rail |
| Shop by Category | in view | title fades, columns fade-up | base | 60 ms stagger | photo scales 1.05 (slow), pill inverts | phone: swipe row |
| Best Seller | in view | groups fade-up | base | 24 px | card lift, add-to-cart morph + fly-to-cart | rail of groups (big / pair / wide) |
| Recommended | in view | rows / cards fade-up | base | 60 ms stagger | as New In | rows: rail; phone grid |

Micro-interactions shared with the other cards: add-to-cart spinner -> check + fly-to-cart arc, favourite heart burst, badge shimmer on the "N% Sold" tag, press scale 0.97 on every pill.
