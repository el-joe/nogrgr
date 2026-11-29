# Elora Velvet (elora-6) home — motion spec

Layered on top of Figma 1:28992 / m 1:25994 (the frames carry no keyframes: `get_motion_context` returns no animated nodes), following `07-motion-guidelines.md`. Tokens: fast 150 ms, base 280 ms, slow 600 ms, `--ease-out` cubic-bezier(.22,1,.36,1), stagger 60 ms. Everything animates `transform` / `opacity` only. Swipe = touch on phones and tablets, mouse drag + trackpad + arrow keys on desktop (Swiper `rail`, `core/motion/rail.js`); RTL mirrors direction. Phones (<= 767) page the stacked groups; tablets and desktop use the free rails.

| Section | Trigger | Motion | Hover / interaction | Slider |
|---|---|---|---|---|
| Hero | load | autoplay 6 s with progress line; Ken-Burns + parallax on the photo, clipped to its own half of the split | CTA press scale .97 | swipe + drag, pager below (active dot grows 13.5 -> 40.4 px) |
| Trust strip | in view | fade, base | - | single static item |
| Categories | in view | items fade-up, 60 ms stagger | photo lifts 4 px and scales 1.05 | rail, all widths |
| Flash Sale | in view | side column, rail and button fade-up | "Explore all" inverts; countdown ticks | desktop: columns of 3 wide cards; tablet / phone: one big tilted tile per slide |
| New In | in view | cards fade-up in sequence | card lift, cart morph + fly-to-cart, heart burst | rail alternating one tall card and a pair of wide cards |
| Trending Now | in view | cards slide from the start side | card lift, cart morph | tablet / desktop: wide-card rail; phone: pages of 3 |
| Shop by Category | in view | title fades, tiles fade-up, 60 ms stagger | photo scales 1.05, arrow button inverts and nudges 3 px | tablet / desktop: rail; phone: pages of 2 x 2 |
| Best Seller | in view | cards fade-up | tilt transition (slow), add-to-cart morph | tablet / desktop: tilted-card rail; phone: pages of a 2 x 2 staggered grid |
| Recommended | scroll | next pages load on scroll (`home.tab` fragments) | as the shared Bloom grid | CSS grid |

`prefers-reduced-motion`: reveals are instant, no autoplay or zoom, hover transitions off.
