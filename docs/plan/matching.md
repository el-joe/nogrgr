# Theme matching: old system vs new project

One section per theme family (Elora, Ecommet, Souqify). Old system = /var/www/multi-vendor (reference only).


## Elora

Inner pages (listing 1:17172 / m 1:21453 / filters m 1:22799, product 1:16245 / m 1:21580, cart 1:17541 / m 1:22029, checkout 1:18245 / m 1:22186, favorites, orders, order details, tracking, empty states). Checked in Chrome at 1440, 375 and tablet widths on elora.localhost:8000 (QA shopper); the earlier passes (`qa-elora-pdp-figma.md`, `qa-elora-card-cart.md`) already matched layout, so this pass looked for what was still missing.

| Page | Logic / behaviour: old system vs new | What was missing in the theme matching (this pass) |
|---|---|---|
| Listing | Old: server-rendered filters + page reload. New: same filter set per Figma (category, brand, price, rating, availability), quick-filter pills, sort, circle categories row; filters shown only when the catalogue has data for them (Figma's Size / Colour / Fabric facets need attribute data the dev store lacks). | Layout, square contain images, cart button and delivery line match. Figma's "200g" weight and the one-line description under the title are not rendered (no weight / short description on the card payload). |
| Product | Old: single template with tabs. New: Figma single column flow, rails (similar / also viewed / recommended) are data driven and hidden when empty; gallery follows photo ratio (user request, decision #114). | Nothing new missing; recommended rail and Product Details block only show when the product has the data (demo product 3 has neither). |
| Cart | Old: full page reload per change. New: Store API + fragments, free-shipping bar, coupon, selection, "people buy with" band. | Payment-methods logos were centred, Figma aligns them to the start: fixed. Empty cart icon was a generic outline: now the Figma illustration (`elo-empty-cart`). Figma's second rail ("Recommended products") only renders when the cart products have recommendations. |
| Checkout | Old: multi-step form. New: single page, saved address card, delivery note, gateway list from DB, Stripe card, Pay button. | Matches; the card form in Figma (card number / expiry / CVC / PayPal / Google Pay) is the gateway's own element here, so only the gateways enabled in the store appear. |
| Favorites | Old: wishlist table. New: card grid, search, three rails. | Empty state used a plain heart outline: now the Figma broken-heart glyph (`elo-empty-heart`); title spacing "yet !?" per Figma. |
| Orders list | Old: table with filters. New: tabs by status, search, cards with actions (view, track, reorder, review / cancel). | Empty state used an outline box and different copy: now the Figma orange box illustration (`elo-empty-box`), "No Orders yet !?", "Continue Shopping" (keys `elora_pages.orders.*`); empty circle 96px per Figma. |
| Order details / tracking | Old: details page only. New: details + tracking timeline, map, support card. | Not re-checked with data: the QA shopper has no orders, so these two frames (1:18739, 1:19981 and mobile) were compared against the code from the previous pass only. |

Icons: the three empty-state illustrations were exported from Figma (nodes 1:23545, 1:23279, 1:23317) into `resources/svg/icons/elo-empty-*.svg`.
Tablet: no separate Figma frame; listing 3 columns, cart lines + summary / payment cards side by side, checkout stacked (existing breakpoints, unchanged).
Known leftovers: order details / tracking not visually verified with data; Ecommet/Souqify are covered in their own sections.


## Souqify

Inner pages (category 1:75532 / m 1:76311, product 1:74583 / m 1:77427, cart 1:75039 / m 1:76392, checkout 1:75299 / m 1:76569, favorites 1:75718 / m 1:76864, orders 1:75734 / m 1:77130, order details 1:75862 / m 1:80745, tracking 1:75976 / m 1:80856, empty orders 1:76132 / m 1:77298). Checked in Chrome (own tab, souqify.localhost:8000, QA shopper) at 390, 700-950, 1100, 1440 and 1700 widths through same-origin iframes (the extension cannot resize the window). Earlier passes had already matched the layouts; this pass compared again and checked overflow and image fit on every page.

| Page | Logic / behaviour: old system vs new | What was missing / changed |
|---|---|---|
| Category | Old: server-rendered filters, page reload. New: filters + sort via fragment, quick-filter pills, chips; sidebar only from 1024px. | Grid was 3 columns from 640px up with a fixed 1101px cap. Now 2 (phone), 3 (tablet), 4 (900-1023px, no sidebar), 3 (1024-1599px with sidebar, Figma desktop), 4 (1600px+, main cap 1400px). Cards square, object-contain, verified. Figma weight "200g", "Trending Now" label, "1200 items" copy and sort names (New Arrivals / Top Rated) differ: the store shows its own data (sort keys, delivery badge). |
| Product | Old: one template with tabs. New: Figma flow, rails hidden when empty. | No overflow at 390/820/1440; not re-compared pixel by pixel. |
| Cart | Old: reload per change. New: Store API + fragments, coupon, rails. | No overflow at 390/820/1440; rails render only with recommendations. |
| Checkout | Old: multi-step. New: single page, address modal, gateways from DB. | No overflow at 390/820/1440. |
| Favorites / Profile | Old: wishlist table, profile form. New: card grid, account sidebar. | Matches; no overflow. |
| Orders list / empty | Old: table with filters. New: status tabs, search, cards. | Empty state matches Figma 1:76132 (illustration, copy, dark Continue Shopping). Sidebar also lists Refunded and Settings groups (extra vs Figma, functional). |
| Order details / tracking | Old: details page only. New: details + tracking timeline. | Not verified with data: the QA shopper has no orders. |

Known leftovers: order details / tracking with data, product/cart/checkout pixel compare at tablet.
