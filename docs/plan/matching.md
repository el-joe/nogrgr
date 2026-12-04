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


### Elora follow-up pass (2026-12-04, with data)

QA data: the QA shopper (qa-be-shopper@example.test) now has three orders in each QA store (shipped, processing, delivered; cloned from the demo orders, with item photos, a saved shipping address, carrier FedEx / TRK123456789 and three tracking events on the shipped one). Checked in Chrome (own tab, elora.localhost:8000) at desktop width and through a 375px same-origin iframe.

- Orders list (1:18739), order details (1:18987), tracking (1:19981): layout, buttons, status pills, orange Download invoice, Payment Summary, Shipping Information, "Current Status" card on the active step and the product / live tracking / help cards all match with real data. Stacked two-tile thumbnail matches.
- Tracking timeline: Figma shows a description line under each step title ("Your order has been placed successfully"); the page only shows the location, because the event model has no description field (not changed: needs PHP, outside this design-only pass).
- Mobile filters (1:22799): drawer structure matches (logo, close, accordions, orange show / reset). Figma's Brand / Size / Colour / Fabric facets do not appear because the dev catalogue has no brand or attribute data for them; the store only lists facets it has.
- Mobile product: the platform label ("Fast Delivery") overlaps the yellow promo bar on the gallery's bottom edge. A fix (`.sf-plabel-gallery.epd-label-raised`, raised 44px) is already in the working tree of `elora-pdp.css` from another change but is not in the built assets yet; it needs a Vite build to show. Not committed here.
- Bottom sheets: see the third pass below.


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

## Ecommet

Scope: inner pages of the Ecommet theme against Figma `2wXSYbP5gQSJHiVQWJJpSf` (design only; PHP and JS untouched). Checked in Chrome on `demo-store.localhost:8000` at 1440 / 1024 / 768 / 375 (iframe widths, as the QA browser window is 3440 wide).

| Page | Figma | Matched in this pass | Behaviour differences vs old system / Figma (kept on purpose) |
|---|---|---|---|
| Category, category menu, filters | 1:1693, 1:2979, 1:1796 | already matched in earlier passes (circles, chip row, accordion filters) | Figma has no per-category "Sort by" chip; we keep sort + filter chips because the old system sorted. |
| Best Selling | 1:1191 | already matched | Figma shows only "Filter by category"; we also keep Filters + Sort selects (old system had both). Demo products have no "Star seller" / strike price data, so those card parts only show with data. |
| Product details | 1:3380 / 1:3073 | matched earlier | Extra popups (delivery estimate, reviews, share) come from client "Storefront additions" frames. |
| Cart / empty cart | 1:1348, 1:1240, m 1:3210, m 1:3329 | verified at 1440 / 375: summary, trust blocks, picks grid | Pink "Free shipping on all orders" banner only shows when the store defines a free-shipping threshold (old system: same). |
| Checkout | 1:1520 / m 1:3540 | breadcrumb row, 20px section titles, summary without card, black pill pay button | Figma shows email / name / phone fields for guests; the new checkout needs a signed-in customer with a saved address book (old system same since guest checkout was removed) and shows delivery options + billing-same toggle from the "Storefront additions" frames. Card number fields are Stripe Elements, not Figma's static inputs. |
| Profile | 1:1833 / m 1:3670 | account shell: 201px icon menu with active bar, grey #fafafa cards, 20px titles over a #c4c4c4 rule, `Label: value` rows, Edit as grey text; breadcrumb is "Home > Profile" | Figma menu lists Your reviews, Credit balance, Coupons & offers, Browsing history, Payment methods: these have no route in the new project (no wallet / history features), so the menu shows the existing pages (Orders, Returns, Wishlist, Support, Addresses, Profile, Notifications). Date of birth is not stored. Figma mobile profile is a link hub; the new one keeps pill tabs above the content. |
| Orders (all / pending / processing / shipped / delivered / cancelled) | 1:1871, 1:2353, 1:2384, 1:4110, 1:2518, 1:2615 and mobile | chips + search on one row, light chips, white bordered cards, black price | Extra "Refunded" tab and returns come from the old system. |
| Order details (processing / shipped / delivered) | 1:2241, 1:2126, 1:2014, m 1:3848 | single column of white bordered cards (header, items, tracking, address, payment, actions) | Tracking timeline + activity log + cancel / return / review actions are old-system features not in Figma. |

Missing in the theme before this pass: account shell still used the Elora-style customer card + stacked menu card; checkout kept a card around the summary and a theme-coloured pay button; order details used a 2-column layout; order chips were dark-bordered pills.

Icons: account menu document / user / like-tag exported from Figma nodes 1:834 / 1:838 / 1:841 (`components/storefront/ecommet/account-icon.blade.php`). Other menu items keep the shared icon set (no Figma icon exists for them).

### Souqify follow-up pass (2026-12-04, with data)

Same QA data as above (orders on souqify.localhost:8000). Product page was also given a description, summary and 250 g weight on store product 7 (store override) to see the Description tab; the override was not picked up by the page, so the empty-description card still shows "The store has not added a description yet" (copy and layout of the card match Figma 1:74707).

- Product 1:74583: desktop compared section by section (info column, free-shipping box, four tiles, add to cart, tabs with yellow Free Delivery / Easy Returns card, User Reviews summary + bars, "Complete the Collection" rail with arrows). Layout matches. Gaps are data only: Figma's vertical thumbnail column, "Only 4 left", struck price and weight need a product with several images / a discount (the QA demo products have one image). The payment logos in the yellow card follow the store's configured badges (Visa / Mastercard), Figma shows Visa / Tabby / Tamara.
- Checkout 1:75299 compared with the live page: shipping card, delivery options, payment details, order summary, Pay button, Delivery / Easy Returns tiles all in the same order and size. The Stripe card form is the gateway's own element.
- Order details 1:75862 and tracking 1:75976 with data: same structure (items card, shipping information with carrier / tracking number, payment summary, Track Order / Reorder / Download invoice, stepper, tracking history, map placeholder card, shipping address, package details). The map is a placeholder card until a carrier reports a position.
- Phone product (1:77427): top bar plus back / favourite / share row, gallery, price, stock, buy bar above the tab bar (the earlier pass followed 316:27078 for the bar above the tab bar).
- Not re-compared in this pass: cart 1:75039 / 1:76392 pixel by pixel, checkout 1:76569 and profile frames (1:76864, 1:77130, 1:77354, 1:77298, 1:80745, 1:80856, 1:75718, 1:75734, 1:75862 mobile, 1:76132), tablet widths and RTL.


Leftovers pass (2026-12-04, Chrome on `demo-store.localhost:8000`, iframes 390 / 600 / 820 / 1440, LTR + RTL; Ecommet has no dark mode, so none checked):
- Best Selling (1:1191): only the period pills and the "Filter by category" select are in the top row now; the Filters button and the Sort select are no longer rendered on that page (other listings keep them). Sorting there is the default best-selling rank.
- Mobile profile (m 1:3670): the profile page opens with the link list in one white card (icon + label rows, existing account routes only); the other account pages keep the pill tabs. Works in RTL.
- Order states: pending payment, processing and cancelled lists and details checked (cancel / complete payment / reorder buttons per state, cancelled banner). Demo orders `DM1-QA9001..9003` were added for demo.customer12 in dev.
- Order thumbnails were empty because the demo seeder never filled `order_items.image_url`; the seeder now copies the product photo and the dev DB was backfilled. The thumb tile was already square, object-contain.
- Tablet (820 / 600) pass of category, product and best selling: no changes needed.


### Elora third pass (2026-12-04, sheets, tablet, RTL)

Chrome, own tab, elora.localhost:8000, 390 / 768 / 820 / 1024 same-origin iframes, en and ar.

- Mobile product label: "Fast Delivery" now sits above the yellow promo bar (the `.epd-label-raised` rule was committed by the badges pass; assets rebuilt and verified at 390).
- Phone bottom sheets (delivery 1:23053, Why choose 1:23152 / 1:21580, every `.mo-sheet` without a mode): the close button is the white 44px circle straddling the top edge, 24px medium title, 24px top radius, no grabber. The panel no longer scrolls itself, its body does, so the circle is not clipped (`elora.css`). "Why choose {store}" gets a centred title with the green shield-check (CSS mask, no markup change).
- Delivery sheet gap: Figma's table has a second "Costs: Free" row; the page only has the delivery time (and courier when set) because no shipping-cost value is passed to the sheet (needs PHP, not changed). Day bars, orange "Fastest delivery in N days", info line and "Change" link match.
- Phone header: Figma 1:21580 draws a plain row (back, search, favourite, share); the live page keeps the shell header above that row because the later shell spec (`storefront-shell-spec.md`, 315:24172) defines it that way. Left as is.
- Tablet 768 / 820 / 1024 (category, product, cart, checkout, favourites, orders, order details, tracking): no horizontal overflow. Product gallery was a full-width square (605px at 820): photo now capped at 520px between 640 and 1023px.
- RTL: product and delivery sheet mirror correctly (close circle moves to the start side).
- Dark mode: the Elora storefront has no dark theme in the Figma file or the CSS, not applicable.
- Tracking timeline description line under each step: done (order_tracking_events.description, default text per status in commerce::fulfilment.descriptions; Elora, Souqify and the shared timeline of Ecommet/others render it). Verified en in Chrome on Elora and Souqify.


### Souqify third pass (2026-12-04, phone frames, tablet, RTL)

Chrome, own tab, souqify.localhost:8000 (QA shopper, orders 7513ff85... shipped), 390 / 768 / 820 / 1024 iframes, en and ar.

- Store override description / summary "not showing": not a bug. The page reads `product_overrides` (tenant DB, keyed by the central product id, translatable per locale, no fallback to other languages) and falls back to the central text. The earlier QA edit had not created a `product_overrides` row (the `store_products.summary / description` columns are only read for own products). After inserting an override row for central product 22857 (store product 7) the summary under the price and the Description tab show the store text. Nothing changed in PHP.
- Cart 1:75039 desktop compared section by section (breadcrumb, free-shipping bar, line cards, order summary, promo, payment logos, orange "Free Shipping" rail, Complete the Collection, Recommended / Hot Deals / Explore rails): matches; live adds "Select all / Remove selected" (functional). Cart mobile 1:76392 matches (progress bar, compact lines, orange rail, rails, bottom Check out bar above the tab bar).
- Checkout mobile 1:76569: shipping card, lines, Order Summary with discount code, Payment methods / Free returns tiles, Delivery Options, Payment details, Powered by line, Pay bar: same order and styling. Footer shows under the form on the live page (Figma frame ends at the Pay bar).
- Phone product 1:77427 vs live: Figma draws a single white row (back, search, favourite, share), no tab bar, buy bar at the bottom. Live follows the shell spec frames (316:26699 top bar + search, action row, buy bar above the tab bar), which are the later client frames and are documented in `storefront-shell-spec.md`; kept. Remaining differences are data (thumbnail strip, "Limited Edition" tag, several photos).
- Favourites m 1:76864, orders m 1:77130, empty orders m 1:77298, orders desktop 1:75734 / favourites 1:75718: match with data (two-column favourite cards, status pills, View link, extra action buttons are functional).
- Order details m 1:80745 and tracking m 1:80856: the phone bar clipped the title ("#DEMO-1..." / "Tracking Or...") because six controls share it; buttons are 34px, 6px gap and a 16px title now (`souqify-account.css`). Content matches (items, shipping information, payment summary, stepper, status card, package details, Need Help card; live tracking is a map placeholder card, Figma shows a button).
- Offers m 1:77354: not compared in detail; it renders the offers page (same rails / banners as the home).
- Tablet 768 / 820 / 1024 (category, product, cart, checkout, favourites, orders, details, tracking, offers): no overflow. Product gallery photo capped at 520px between 640 and 1023px.
- RTL (ar) at 390: product, cart, checkout, orders, tracking mirror correctly. Phone add-to-cart label was truncated in Arabic ("... 901.70 - add"): 14px / 8px gap below 420px.
- Dark mode: none in the Souqify storefront (no Figma dark frames), not applicable.
- Tracking timeline description line under each step: done (see Elora note).
- Elora delivery sheet: second row Costs (Free / amount from ShippingQuoteService / Calculated at checkout) added. Verified en in Chrome.
