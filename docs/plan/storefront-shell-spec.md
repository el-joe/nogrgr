# Storefront shell on phone + tablet — design spec (items 9, 10, 12, 13 + product label)

Figma file `2wXSYbP5gQSJHiVQWJJpSf`, page "Storefront additions" `97:10147`. All frames are new; client pages were only read. Client bottom menus are placed as component instances; headers and bars are faithful copies built from each family's tokens (`Storefront` variable collection, one mode per family).

Applies below 1024 px: phone frames are 390 x 844, tablet frames 820 x 1180. Frame names follow `<Family> / <Page> / <phone|tablet> / <state>`.

| Section | Node |
|---|---|
| Ecommet | `316:26589` |
| Elora | `315:26610` |
| Souqify | `316:29017` |
| Shared default avatar | `316:29089` (board `316:29088`) |

## 1. Frames

| Page / state | Ecommet (phone · tablet) | Elora (phone · tablet) | Souqify (phone · tablet) |
|---|---|---|---|
| PDP: top bar + actions, buy bar above menu | 316:24763 · 316:24843 | 315:24172 · 315:24280 | 316:26699 · 316:26800 |
| PDP, second variant | — | v1 gradient bar + floating pill menu 315:25312 | — |
| PDP, RTL (ar) | 316:25709 | 315:25406 | 316:27753 |
| Cart: checkout bar above menu | 316:24936 · 316:25029 | 315:24383 · 315:24486 | 316:26898 · 316:26996 |
| Cart, RTL (ar) | 316:25789 | 315:25495 | 316:27841 |
| Checkout: pay bar above menu | 316:25105 · 316:25181 | 315:24575 · 315:24664 | 316:27078 · 316:27160 |
| Listing: fixed bar above menu, label on cards | 316:25301 · 316:25477 | 315:24806 · 315:25004 | 316:27295 · 316:27486 |
| Order tracking: live bar above menu | 316:25559 · 316:25641 | 315:25097 · 315:25190 | 316:27574 · 316:27662 |
| Notifications: list | 316:25903 · 316:26017 | 315:25620 · 315:25745 | 316:27961 · 316:28081 |
| Notifications: empty | 316:26084 · 316:26151 | 315:25824 · 315:25903 | 316:28155 · 316:28229 |
| Notifications: loading skeleton | 316:26247 · 316:26343 | 315:26011 · 315:26119 | 316:28332 · 316:28435 |
| Notifications: list, RTL (ar) | 316:26445 | 315:26230 | 316:28545 |
| Product label: card + gallery chip | 316:26588 | 315:26609 | 316:29016 |

Home top bars (phone · tablet):

| Family | Variant | Guest | Signed in |
|---|---|---|---|
| Ecommet | all pages (one bar) | 316:26509 · 316:26529, RTL 316:26549 | 316:26467 · 316:26489 |
| Elora | v1 (gradient, greeting) | 315:26265 · 315:26300 | 315:26339 · 315:26378 |
| Elora | v4, v6 (white, greeting) | 315:26402 · 315:26426, RTL 315:26570 | 315:26454 · 315:26482 |
| Elora | v2, v3, v5 (dark, menu + logo) | same bar, bell without count | 315:26514 · 315:26546 |
| Souqify | v1, v2, v3, v6 (menu + name) | same bar, bell without count | 316:28580 · 316:28615 |
| Souqify | v4 (greeting + search pill) | 316:28653 · 316:28691, RTL 316:28977 | 316:28733 · 316:28775 |
| Souqify | v5 (greeting + tabs) | 316:28814 · 316:28853 | 316:28896 · 316:28939 |

## 2. Item 9 — bottom menu on every page, fixed bars stacked above it

One contract for the three families (each family's menu partial sets the variables):

| Variable | Meaning |
|---|---|
| `--sf-nav-h` | menu height including anything that sticks out above it (raised cart circle) |
| `--sf-nav-bottom` | menu distance from the viewport bottom, including `env(safe-area-inset-bottom)` |
| `--sf-nav-clear` | `--sf-nav-bottom + --sf-nav-h`: where the next thing above the menu may start |
| `--sf-bar-gap` | `8px` in all three families |

Every bottom-fixed bar: `bottom: calc(var(--sf-nav-clear) + var(--sf-bar-gap))`. Page bottom padding = `--sf-nav-clear + --sf-bar-gap + bar height + 16px`. Remove every "hide the menu on this page" rule.

| | Ecommet | Elora v2–v6 (bar + raised cart) | Elora v1 (floating pill) | Souqify (all variants) |
|---|---|---|---|---|
| Menu (client component) | pill 361 x 56, radius 100 | 375 x 80 box; raised cart circle rises 20 above the box | 375 x 80 box, nothing above it | full-width strip, 80 high |
| `--sf-nav-h` | 56 | 100 (80 + 20 circle) | 80 | 80 |
| `--sf-nav-bottom` | 16 + safe area | 8 + safe area | 8 + safe area | 0 + safe area (strip background extends into the safe area) |
| Stack gap | 8 | 8, measured from the top of the cart circle | 8 | 8 |
| Bar container | no card: bar and menu sit in one white sheet, padding 8 / 16 / 16, shadow 0 -4 12 rgba(0,0,0,.06) | white card, radius 32, padding 8, shadow 0 4 7 rgba(0,0,0,.1), 16 from the screen edges | same as v2 | white card, radius 16, padding 8, shadow 0 2 12 rgba(0,0,0,.1), 8 from the screen edges |
| Bar height | 40 (sheet total 128) | 64 (48 controls + 2 x 8) | 64 | 72 (56 controls + 2 x 8) |
| Bar width, phone | viewport - 32 | viewport - 32 | viewport - 32 | viewport - 16 |
| Bar width, tablet | 361, centred (same as the menu pill) | max 480, centred | max 480, centred | viewport - 16 |
| Menu, tablet | pill centred | centred, phone width | centred, phone width | strip full width, items centred at phone width, top line full width |
| z-order | menu 40 · bar 39 · video picture-in-picture 38 · page 0 (sheets and modals stay above all of these) | same | same | same |

Bar contents, start to end (RTL mirrors the order):

| Page | Ecommet | Elora | Souqify |
|---|---|---|---|
| PDP | stepper pill (− qty +, 40 high, 1 px border #E8E8E8, radius 32) · "Add to cart" pill, fills the rest, #242424. The stepper is new for Ecommet. | stepper pill (#F6F5F5, two 32 round white buttons) · "Add to cart" pill with cart icon (favourite stays in the action row only, #210) | "Add to cart - price" button (radius 12) · stepper (96 x 56, #F0F0F0, radius 8) |
| Cart | Total (12 muted over 18 Medium) · "Check out" pill | Total · "Check out" pill with arrow; bar start padding 20 | Total · "Check out" button |
| Checkout | "Pay $x" pill, full width | "Pay $x" pill with arrow | "Pay $x" button |
| Listing | Filter · Sort by, two outlined pills of equal width | "filter | sort by" pill, hugging, centred, no card | "n Items in cart - total" button (cart bar) |
| Order tracking | "Live Tracking" pill | "Live Tracking" pill | "Live Tracking" button |

A page with no fixed bar (notifications, account, home) shows the menu alone at `--sf-nav-bottom`.

## 3. Item 10 — top bar with search on every inner page

Rule: below 1024 px the theme's own top bar never disappears. The page's own actions sit in a row under it.

Every action appears once per view at any width.

| Page type | Ecommet | Elora | Souqify |
|---|---|---|---|
| Home, listing, search, PDP | status area, then bar 48 high: logo · search field (fills) · language/currency · bell · menu | theme bar (variant, see section 4) + search pill 54 high, radius 32, overlapping the bar's bottom edge by 22 (v1: 24) | gradient bar 128 high incl. status area + search pill 54 high overlapping by 21 |
| PDP action row (under the top bar, scrolls with the page) | padding 12 / 16; back 36 round; favourite + share 36 round, gap 8; 1 px border, white fill | back 48 round; favourite + share 48, gap 12 | back 38 round; favourite + share 38, gap 8 |
| Title-bar pages: cart, checkout, order tracking, account, auth, notifications, CMS | same top bar as above (search already in it); page title 20 Medium is the first line of the content | title bar: back 48 · title 20 Medium … language 40 · bell 40 · **search 40** (last). Search opens the search overlay. | title bar: back 38 · title 20 Medium … language 38 · bell 38 · **search 38** (last) |

- Page actions that already exist in a title bar (for example "clear cart") go before language, bell and search.
- Elora and Souqify PDPs drop their own back / search / favourite / share bar; back, favourite and share move to the action row.
- Sticky: top bar `position: sticky; top: 0; z-index 30`; padding-top `env(safe-area-inset-top)`.
- Souqify Kids home keeps its own icon.

## 4. Items 12 and 13 — account action, language, notifications

Top-bar contents, start to end:

| Family / variant | Start | End | Change |
|---|---|---|---|
| Ecommet | logo · search | language/currency (as today) · **bell 24** · menu | bell added |
| Elora v1 | **avatar 44 + account text** | **language 40** · bell 40 (white circles, accent icon) | greeting replaced; language added |
| Elora v4, v6 | **avatar 44 + account text** | **language** · bell (accent icons, no circle) | greeting replaced; language added |
| Elora v2, v3, v5 | menu + label · logo | **language 40** · bell 40 | language added |
| Souqify v1, v2, v3, v6 | menu · store name | **language 38** · **bell 38** · cart 38 | language and bell added |
| Souqify v4 | **avatar 44 + account text** | **language** · **bell** · cart (40, tinted circles) | greeting replaced; language and bell added |
| Souqify v5 | **avatar 44 + account text** | search · cart · **language** · **bell** (24 icons, gap 14) | greeting replaced; language and bell added |

Account text (replaces "Welcome" / "Hello" / "Hi, name"):

| State | Avatar | Line 1 | Line 2 | Target |
|---|---|---|---|---|
| Guest | default avatar | "Login / Register" 16 Medium + chevron 16 | none | login page |
| Signed in | default avatar (customers have no photo) | customer name 18 Medium, one line, ellipsis | delivery address 12 Medium + chevron, where the theme shows one | account |

Default avatar: `backend/resources/images/storefront/avatar-default.svg`, 96 x 96, shown at 44. Bust #AEB4BF on #ECEEF2 with a 1.5 px ring rgba(11,18,32,.08), so it reads on white, dark, orange and blue bars.

Bell:

| State | Look | Target |
|---|---|---|
| Guest | no badge | login |
| Signed in, nothing unread | no badge | notifications page |
| Signed in, unread | count pill, 16 high, min-width 16, 10 Medium white on the family's danger colour, at the top-end corner (offset -2 on circle buttons, -6 on bare 24 icons); "9+" above 9 | notifications page |

Language button: globe icon; opens the existing language sheet. Rule 13: an action is added to the top bar only when the page and the bottom menu do not already offer it.

## 5. Notifications page

| Part | Spec |
|---|---|
| Top | Ecommet: top bar, then "Notifications" 20 Medium in the list header. Elora, Souqify: title bar "Notifications". |
| List header | start: "n unread" chip (accent-subtle fill, accent text, 12 Medium, pill) · end: "Mark all read" (double-check icon 18 + 14 Medium, accent). With nothing unread: "All caught up" in muted text, action at 50 % opacity and disabled. |
| Groups | by day: Today, Yesterday, Earlier. Label 13 Medium muted; 12 gap; one card per group (surface, 1 px border, family card radius 12 / 10 / 14). |
| Row | padding 12 / 14, gap 12. Icon circle 40 · title 15 / 20 · body 13 / 18 muted, max 2 lines · time 12 muted. Rows separated by a 1 px border line. The whole row is the link. |
| Unread row | row fill accent-subtle at 45 %, title Medium, 8 px accent dot at the end. Read row: no fill, title Regular, no dot. |
| Type icon | order update: truck or box, info colour on info-bg · offer: percent, warning on warning-bg · back in stock: refresh, success on success-bg. |
| Empty | 96 circle (accent-subtle) with bell 40 · "No notifications yet" 18 Medium · one line of muted text, max 280 wide · "Continue shopping" button, 220 wide, in the family's button style. |
| Loading | same header and group cards; grey blocks (#EAEAEA / #F0F0F0, radius 4): circle 40, lines 180 x 14, full x 12, 64 x 10. Pulse 1.2 s; static with reduced motion. |
| Tablet | content column max 640, centred; padding 24. |
| Bottom | bottom menu alone, no fixed bar. |

## 6. Product label chip (as built, decision #175)

Markup: `backend/resources/views/components/storefront/product-label.blade.php`, styles `.sf-plabel` in `resources/css/storefront/sf.css`. Documented, not redesigned.

| | Card, viewport ≥ 480 | Card, viewport < 480 | Gallery (PDP) |
|---|---|---|---|
| Position | bottom-start of the photo, inset 8 | inset 6 | inset 12 (Souqify: 56 from the bottom when the promo bar is shown) |
| Padding | 3 x 8 | 2 x 6 | 5 x 12 |
| Text | 11 / 16 Medium, letter-spacing .2 | 10 / 16 | 13 / 20 |
| Icon · gap | 12 · 4 | 12 · 4 | 16 · 6 |
| Max width | 100 % - 80 | 100 % - 62 | 100 % - 96 |

Fill `--sf-accent-subtle`, text and icon `--sf-accent`, radius `--sf-radius-input` (8 / 6 / 8). One line with ellipsis; not clickable.

## 7. RTL

- Every row mirrors: logo / menu / account at the right, language and bell at the left; search stays the last action, at the far left of title bars.
- Back arrow and chevrons flip; search magnifier and camera swap sides inside the pill.
- Bottom bars mirror: Ecommet and Elora stepper at the right, call to action at the left; Souqify button at the right, stepper at the left. The stepper keeps − at the start and + at the end.
- Unread count sits at the top-left corner of the bell; the unread dot in a list row sits at the left.
- Label chip moves to the bottom-right of the photo.
- Bottom menu order mirrors. The RTL menus in the frames are redrawn copies (layer name "RTL copy"), because the client components are LTR only; build them from the client components, not from these copies.
- Prices, order numbers and phone numbers stay LTR.

## 8. Conflicts with client frames (the new instruction wins)

| Client frame | Conflict | Now |
|---|---|---|
| Ecommet PDP `1:3205` | 16 px between "Add to cart" and the menu; no stepper | 8 px; stepper added |
| Elora PDP `1:21984`, Souqify PDP `1:77802` | own bar: back · search · favourite · share, theme bar hidden | theme top bar stays; back / favourite / share in a row under it |
| Elora PDP `1:22018`, checkout `1:22449`, listing `1:21569`, tracking `1:23896`; Souqify PDP `1:77840`, cart `1:76558`, checkout `1:76859`, category `1:76380` | bar at the bottom edge, no menu | menu shown, bar 8 px above it |
| Elora PDP bar `1:22018` | stepper and "Add to cart" only | unchanged: favourite lives in the action row only (#210, one action once per view) |
| Elora home `1:21411`, Souqify homes `1:78958`, `1:79267` | "Hi, Abdullah" with a customer photo | default avatar + "Login / Register" or the customer name |
| Elora and Souqify title bars (`1:22137`, `1:76517`) | title only, or back + title | language, bell and search added at the end |

## 9. Product share modal (decision #211)

Figma page "Share modal — storefront" `322:10147` (spec note `327:11131`). Markup `x-sf::share-modal` (rendered once per product page, moved to `<body>`), behaviour `resources/js/storefront/core/share.js` on `motion/sheet.js`, styles `resources/css/storefront/sf-share.css` (imported by every variant bundle).

| | Ecommet | Elora v1–v6 | Souqify v1–v6 |
|---|---|---|---|
| Trigger, desktop | 40 circle beside the heart in the buy row (new) | existing 48 circle beside the heart | existing "Share" in the action row under "Add to cart" |
| Trigger, < 1024 | 40 circle on the gallery's top-end corner (new) | existing share circle in the PDP action row | existing share circle in the PDP action row |
| Dialog radius / sheet top radius | 16 / 24 | 24 / 24 | 14 / 20 |

- ≥ 640 px centred dialog 600 wide; < 640 px bottom sheet with a 20 px drag strip (touch + mouse drag, closes past 30 % or on a flick). One trigger per view (#210).
- Targets: 5 per row on desktop (96 cells), 4 per row on the phone (80 cells). Messenger shows only on touch devices (app link; the web send dialog needs a Facebook app id the platform does not have); "More…" only on the sheet when `navigator.share` exists.
- Links: store canonical product URL (#191 / #192) + `lang` + `utm_source=<network>&utm_medium=share&utm_campaign=product_share`; copy uses `utm_source=copy_link`.


## 10. Banner sizes (decision #214)

One desktop and one phone size per banner placement, identical in all 13 themes (`App\Shared\Media\BannerSize`). Panels refuse smaller or differently shaped images (±0.5 %); larger same-shape images are downscaled.

| Placement | Desktop upload | Phone upload | CSS box desktop ≥ 1024 | CSS box tablet 640–1023 | CSS box phone < 640 |
|---|---|---|---|---|---|
| home.hero | 1440 × 540 (8:3) | 780 × 416 (15:8) | height 540 | width × 3/8 (desktop image) | 100vw × 8/15 (208 at 390) |
| home.side | 936 × 520 (9:5) | 780 × 416 (15:8) | 466 × 258 (Market tiles) | width × 5/9 | hero slide 208 / hidden on Market |
| home.promo | 1350 × 600 (9:4) | 720 × 400 (9:5) | height 300 (670 wide cards) | width × 4/9 | (100vw − 32) × 5/9 (199 at 390) |
| flash sale | 1440 × 160 (9:1) | 780 × 208 (15:4) | height 160 | width × 1/9 | 100vw × 4/15 (104 at 390) |

Markup: the box element gets `sf-bx sf-bx-<slot>`, the art is `<x-sf::banner-media :banner size="<slot>">` (phone `<source media="(max-width: 639px)">`; `cover` only for art in the box's shape, else contain over a blurred copy; `mirror` when the theme's text sits on the inline-start side). Styles: `resources/css/storefront/sf-banners.css`. Panel field: `<x-ui::banner-image>`.
