# Client December list — browser regression (2026-12-03)

Independent QA pass, browser only (Claude in Chrome, own tab; curl for headers / guest HTML). No Pest,
no `php artisan test`, no Playwright. Built behaviour checked against decisions #173–#191, the shell spec
(`docs/plan/storefront-shell-spec.md`) and the client's own wording.

Environment: `vendor.localhost:8000` (Ecommet, signed in as `qa-be-shipcheck@example.test`),
`elora.localhost:8000` (Elora 1, `qa-be-shopper@example.test`), `souqify.localhost:8000` (Souqify 1,
`qa-be-shopper`), admin `localhost:8000/admin` (`qa-be-admin`), vendor panel `<store>/admin` (`qa-be-order`).
Themes switched only with signed theme-preview links (`ThemePreviewService::url`), ended with `?theme_preview=off`.
Widths 390 / 820 through a same-origin iframe harness inside the 500 px window; desktop not re-tested.

## Summary

| # | Client item | Result | Defects |
|---|---|---|---|
| 1 | Badges (admin, vendor panel, cards, PDP) | PARTIAL | QA-DEC-005, QA-DEC-006 |
| 2 | Labels on storefront | PARTIAL | QA-DEC-001 |
| 3 | Fixed shipping, delivery charges, branches | PARTIAL | QA-DEC-004, QA-DEC-012 |
| 4 | Coupons + flash sales (admin vs vendor) | PASS | — |
| 5 | Affiliates + calculations | PASS | — |
| 6 | Admin settings missing from old project | PASS | QA-DEC-009/010 (language form, see 15) |
| 7 | Vendor settings missing from old project | PARTIAL | QA-DEC-008, QA-DEC-011 |
| 8 | Vendor → admin payouts | PASS | QA-DEC-007 (copy) |
| 9 | Bottom menu on every page, bars 8 px above | PASS | — |
| 10 | Top bar with search button | PASS | — |
| 11 | Hide / show product weight | PASS | — |
| 12 | "Welcome / Hello" → Login / Register or name | PASS | — |
| 13 | Language + notifications in top bar | PARTIAL (fails on some pages) | QA-DEC-002 |
| 14 | AI actions + provider switch (screens only) | PASS | — |
| 15 | Admin generates languages for free | PARTIAL | QA-DEC-009, QA-DEC-010 |
| 16 | Vendor approves / rejects new central products | PASS | — |
| + | Country detection → language + currency | PASS | — |
| + | Storefront < 500 ms | PASS | — |
| + | SEO (description, canonical, hreflang, noindex, sitemap, robots, JSON-LD) | PASS | — |
| — | Found on the way | — | QA-DEC-003, QA-DEC-013, QA-DEC-014 |

Defects by severity: blocker 0 · major 5 (001, 002, 003, 004, 005) · minor 7 (006–012) · cosmetic 2 (013, 014).

## What was tested, per item

**1 Badges.** Admin hub `/admin/catalog/badges/{badge}`: lists New in (TV, headphones), Featured (camera,
controller, console), Recommended (laptop, phone), Trending (earbuds, watch, speaker), Best selling empty;
country selector: Egypt list empty with the "uses All countries" hint; `?country=999999` is refused (redirect,
no 500). Storefront: home sections of all three stores follow the lists (Souqify "Trending This Week",
"New Arrivals", "Featured Products", "Recommended Products"; Elora "Trending Now", "New Arrivals",
"Recommended For You"; Ecommet ribbons). Card tags map 1:1 to the lists on Souqify (`sq-pc-tag`), Elora 1
(`v1-card-badge`) and Ecommet; PDP tag (`sqd-tag` / `epd-badge` / `eco-tag-red`) correct for all 19 products
of every store. Vendor panel `/admin/catalog/badges/3`: added the oven to Featured → its Ecommet PDP showed
"Featured" at once; removed it again. Edge: removing a platform ("read-only") row → QA-DEC-005.

**2 Labels.** Admin labels: "Only {stock} left - delivered by {delivery_date}", "Gift ready". Rendered on
cards (Ecommet 22 chips on home) and PDP gallery in all three families with resolved placeholders
("Only 40 left - delivered by 8 December", speaker "Only 33 left"). Store override: vendor product edit
has a "Show in my store" tick per label; the vendor store hides label 1 on the speaker
(`hidden_label_ids [1]`) and its PDP shows "Gift ready" while Elora / Souqify show the stock label.
Overlap scan of every visible chip against card buttons, 13 themes × home + listing × 390 / 820 × en / ar →
QA-DEC-001.

**3 Shipping.** Fixed shipping per line, not per unit, recomputed by hand: vendor speaker 69 + 25 % markup
+ SA 540 g × 0.002 = 87.33, EG 88.14, AE (no rate) 86.25 — vendor price grid matches. Live order on Elora
(SA, Stripe test card 4242…): oven 2 × 389 + fixed 64.00 (32 kg × 0.002) − store flash 10 % = 757.80; air
fryer 89 + 10.40 − platform flash 20 % = 79.52; items 837.32; 69.2 kg → "QA Gulf" free band → shipping 0;
cart, checkout ("You will be charged 837.32 USD"), stored order and vendor order page agree. Souqify cart
with a 5.2 kg cart adds the 5.00 band; Souqify cart shows the free-shipping meter. Admin shipping pages
(fixed costs, rules, branches, settings) return 200. Display issues → QA-DEC-004, QA-DEC-012.

**4 Coupons / flash sales.** Live: platform coupon QAADM15 (15 %) on the order above → 837.32 − 125.60 =
711.72 everywhere (checkout, order page, vendor order page, DB). Split by ORDER_FORMULAS §2: platform =
(778 + 64) + (89 + 10.40 − 19.88) − 125.60 = 795.92; store = 0 − 84.20 (store flash sale, 0 % markup) =
−84.20; sum 711.72 — DB `platform_profit 79592 / vendor_profit -8420`, vendor page "Store share −12 %
−$84.20 / Platform share $795.92". Invalid code "QA-NOPE-999" → "This coupon code is not valid.", total
unchanged. Re-checked the stored orders of #176 by hand from `order_items`: ORD-10010 (store 25 % vs
platform 20 % tie case) 274.18 = 251.38 + 22.80; ORD-10011 (platform flash + store coupon) 60.02 =
48.88 + 11.14; ORD-10012 (free-shipping coupon) 80.55 = 65.80 + 14.75 — all exact.

**5 Affiliates.** Admin program settings load (cookie 30, percentage, 30 %, min payout 50); entering 150 %
is refused with "must not be greater than 100" and nothing is saved. Conversions recomputed: link 250.00 ×
30 % = 75.00; code 20.00 × 10 % = 2.00; link + code 20.00 → higher rate 30 % = 6.00 (`alt_commission` 10 %
kept); affiliate page earned 83.00, paid 60.00, balance 23.00. Store rate field
`affiliate_commission_percent` present on Admin › Vendor › Commission tab. Sign-up flow itself not re-run.

**6 Admin settings.** Mail "Send through the queue" switch present (on); default display currency (USD
"Default · Base"); per-country badge lists (item 1); platform weight switch (item 11). Language form
issues → QA-DEC-009/010.

**7 Vendor settings.** New "Payment readiness" page (en, ar RTL, light + dark): 6 online + 3 compliance
checks with links, "5 items need your attention" → QA-DEC-008. Vendor product edit → QA-DEC-011.

**8 Payouts.** On the Elora order (store share −84.20, collected by platform): "Pay platform $84.20" →
pay page amount due 84.20 · gateway fee 2.74 (2.9 % + 0.30) · total 86.94; paid with the Stripe test card →
result page, `order_settlements` amount 8420 / gateway_fee 274, ledger TX-88037: credit vendor_receivable
84.20, debit platform_cash 86.94, credit gateway_fees 2.74 (balanced); admin Finance › Settlements shows
"$84.20 + $2.74 gateway fee". Copy issue → QA-DEC-007.

**9 / 10 / 12 / 13 Shell.** Matrix: 13 themes × home, listing, PDP, cart, checkout, account profile,
notifications (+ order tracking on Ecommet / Elora) × 390 and 820 × en and ar = 392 page states, signed in
(Ecommet as shipcheck, Elora / Souqify as qa-be-shopper), measured in the iframe harness: visible bottom
menu, visible fixed bars and their distance to the menu, search / language / bell in the top 230 px,
account chip text, greeting text, horizontal overflow. Guest: the same 13 themes × home, listing, PDP,
cart, login, search × en / ar by curl (HTML structure), plus the guest chip text on Elora 4.
- Bottom menu visible on every state; no horizontal overflow anywhere.
- Fixed bars: Ecommet PDP and every Elora 1 / Souqify bar exactly 8 px above the menu; Elora 2–6 bars 30 px
  above the menu box = 8 px above the raised cart circle (22 px) as specified. Ecommet PDP bar in ar:
  stepper on the right, "Add to cart" on the left, − at the start.
- Search reachable in every top bar.
- Chip: Elora 1 / 4 / 6 and Souqify 4 / 5 home + PDP show the default avatar + "QA Shopper" (signed in) and
  "Login / Register" / "تسجيل الدخول / إنشاء حساب" (guest); no "Welcome / Hello / Hi" in any phone /
  tablet top bar (the desktop account link keeps "Welcome", out of scope).
- Bell: count badge, "9+" on Ecommet; opening a row marks it read and redirects to the order (badge 4 → 3);
  "Mark all read" → "All caught up", badge hidden, button disabled; another customer's notification id and
  another customer's order uuid answer 404. Language / bell gaps → QA-DEC-002.
- No console errors on storefront or vendor pages visited.

**11 Weight.** Admin › Settings › Platform › Checkout & API switch off → weight elements on Souqify home 72 → 0,
Souqify PDP 13 → 0 (and the "weighs" sentence 1 → 0), Souqify listing 57 → 0, Elora home 152 → 0, Elora PDP
18 → 0; switched back on → counts restored. Free-shipping meter still shown with the switch off.

**14 AI.** Admin › Integrations › AI: 12 per-action selects, image / speech / web-search / image-input
actions offer OpenAI only; capability table matches decision #187. Every AI button seen is disabled with a
reason: product edit (Fetch AI price data, Generate social media posts, Create your ad: "not connected";
Translate with AI: "failed its last connection test"), Settings › AI translation "Translate selected parts",
Ad Studio "Create a video ad", admin language "Save and generate with AI". No AI output expected (no key).

**15 Languages.** Admin: French made free + active (price required while not free — validation works) →
vendor Settings › Languages "Available languages: français · Free · Enable" → confirm sheet → enabled;
`?lang=fr` serves `lang="fr"` with hreflang fr (English fallback texts, as documented); store switched it
off again, admin set French inactive again. Defects QA-DEC-009/010.

**16 Approval.** Vendor New products: Pending 487 / Rejected 0, category filter, sidebar count. Pending
"qa-new-lamp" has no search hit, no sitemap entry, PDP URL 404. Reject → toast, Pending 486 / Rejected 1 →
Rejected tab → Restore → Pending 487 / Rejected 0. Vendor bell shows the "New products await your review"
digest. Approve not executed (would add a product to the QA store). Vendor panel ar RTL checked.

**Country detection.** Fresh sessions with `CF-IPCountry`: SA → ar / RTL / SAR, EG → ar / EGP, AE → ar /
AED, FR / US (not sold there) → en / store default SAR; `Accept-Language: ar-EG` → ar; `?lang=en` pick then a
later request from EG keeps en (currency EGP); CF wins over `X-Country-Code`.

**Performance** (warm, `Server-Timing total`, ms · central + store queries): Ecommet home 89 (35+28),
listing 66 (25+8), PDP 78 (43+19), cart 78 (29+11); Elora home 131 (35+23), listing 68, PDP 87 (49+24),
cart 70; Souqify home 118 (32+23), listing 60, PDP 78 (49+21), cart 72. All < 500 ms.

**SEO** (3 stores × home, PDP, listing, cart, checkout, login, inbox, search): description on every page,
canonical (clean URL), hreflang ar / en / x-default, `noindex, follow` on cart, checkout, account, search;
JSON-LD WebSite + Organization (home), Product + Offer + AggregateRating + BreadcrumbList (PDP), ItemList
(listing); robots disallows admin, account, cart, checkout, orders, returns, support, favorites;
sitemap 44 URLs each with ar / en / x-default; pending products not in the sitemap.

## Fix round (2026-12-03)

All 14 defects were fixed and browser-verified by the fixing agents (storefront: 001–004, 006, 012–014; panels: 005, 007–011); decisions #193, #194. Items marked PARTIAL above are PARTIAL only because of these defects. Known remainder: with a ready but empty card form, Pay still shows the existing "Payment failed" toast next to Stripe's own field message (left as it was). A fresh independent re-test of the fixed screens has not been run.

## Defects

### QA-DEC-001 — major — Label chip covers the favourite / quick-cart button on Elora 2–6 cards

**Status: FIXED** in `a8fea766` (verified in Chrome by the fixing agent).
- URL: `http://elora.localhost:8000/category` (and `/`) with theme preview elora-2 … elora-6; 390 and 820; en and ar.
- Steps: open the listing in any Elora variant 2–6 below 1024 px; look at a card with a label.
- Expected: chip at the bottom-start corner of the photo without covering any control (spec section 6).
- Actual: the chip sits on top of the card's heart (`v1-card-heart`, Noir `noir-wc-heart`) or Breeze cart
  button (`brz-card-cart`): listing 10–11 of 11 labelled cards, home Elora 2: 32–33 of 34, Elora 3: 17/30,
  Elora 4: 9–10/34, Elora 6: 10/26. The favourite button is only a sliver at the chip's edge and cannot be
  reached. Elora 1, Ecommet and Souqify 1 have no overlap; Souqify 4 home at 390 has 1 side card whose chip
  overlaps `sq-pc-cart`.
- Screenshot: `docs/plan/release-qa/2026-12/qa-dec-label-over-heart-elora6-390.png`.

### QA-DEC-002 — major — Language and notifications missing from some phone / tablet top bars (item 13)

**Status: FIXED** in `70e33900` (verified in Chrome by the fixing agent).
- URLs: `http://elora.localhost:8000/category`, `/search` (all 6 Elora variants); `http://souqify.localhost:8000/category`
  and `/checkout` (all 6 Souqify variants); 390 and 820, en and ar, signed in and guest.
- Steps: open the page below 1024 px and look for the globe and the bell.
- Expected (client): "the top bar must contain change language and notifications if they do not exist in the
  whole page or in the bottom menu".
- Actual: those bars show back + search only (Souqify checkout: back, search, favourite, share); neither the
  page nor the bottom menu offers language or notifications. Decision #186 (e) kept these bars as drawn, but
  the client's rule is not met. Also Elora order details / tracking title bars have the bell but no
  language (decision #189 b) — acceptable only if the client agrees.

### QA-DEC-003 — major — Elora cart: the per-line trash button does nothing

**Status: FIXED** in `d58ba881` (verified in Chrome by the fixing agent).
- URL: `http://elora.localhost:8000/cart` (store theme Elora 1), 500 px window, en.
- Steps: one line with quantity 1 → tap the trash icon next to the quantity ("Remove Digital Air Fryer 5.5 L").
- Expected: the line is removed (or a confirm opens).
- Actual: no request, no dialog, the line stays after reload (tried 3 times). "Remove selected" (SweetAlert
  confirm) works. Dead control.

### QA-DEC-004 — major — Elora order details: unit price excludes fixed shipping and does not add up

**Status: FIXED** in `fa61b843` (verified in Chrome by the fixing agent).
- URL: `http://elora.localhost:8000/orders/ba6c6513-2907-49a7-bb03-c570bdbce7a0` (ORD-10001, KWD display).
- Steps: open the order → Items Ordered.
- Expected (ORDER_FORMULAS §1 display rule): unit = (sub_total + fixed_shipping) / qty = (778 + 64) / 2 = 421 USD
  = KWD 131.484, so "2 × 131.484" − discount 26.297 = 236.671.
- Actual: "Qty 2 × KWD 121.490" (= bare 389 USD) next to the line amount KWD 236.671 and "Discount − KWD 26.297";
  2 × 121.490 − 26.297 ≠ 236.671. Payment summary (subtotal incl. fixed shipping 294.011, total 222.279) is right.
  Ecommet order page shows no unit price and reconciles.

### QA-DEC-005 — major — Vendor badges: "read-only" platform rows can be removed and then show a false state

**Status: FIXED** in `2b0e52ee` (verified in Chrome by the fixing agent).
- URL: `http://vendor.localhost:8000/admin/catalog/badges/3` (Featured).
- Steps: click the trash on "Mirrorless Camera with Lens — admin badge · read-only" → Confirm.
- Expected: either no remove on read-only rows, or a clear "hidden in my store" state.
- Actual: toast "Product removed from Featured", counter 4 → 3, the row still says "admin badge · read-only",
  yet the store PDP no longer shows "Featured" (`store_products.badge_ids = []`). Re-adding the camera lists it
  as "your badge". Removing a "your badge" row also leaves the row on screen until reload.
  (QA left the camera as "your badge" `[3]` and the oven as `[]`, both equivalent on the storefront to before.)

### QA-DEC-006 — minor — "#Best-Selling Item" shown on products that never sold

**Status: FIXED** in `fc5721bc` (verified in Chrome by the fixing agent).
- URL: e.g. `http://souqify.localhost:8000/products/1/demo-oven`, `/products/2/demo-microwave` (also Elora, Ecommet).
- Expected: the computed best-seller tag only for real best sellers.
- Actual: every product without a badge gets it (oven and microwave have `sold_count 0`), because
  `ProductPageService` checks membership in the best-selling rail of 20, which holds the whole catalog of a
  small store.

### QA-DEC-007 — minor — Pay-platform copy contradicts the order's money flow

**Status: FIXED** in `39a1812d` (verified in Chrome by the fixing agent).
- URL: `http://elora.localhost:8000/admin/finance/settle/ba6c6513-2907-49a7-bb03-c570bdbce7a0`.
- Actual: heading text "You collected this order's payment; settle the platform's share (product cost and
  shipping)" and "Product cost $84.20", while the same card says "Money collected by: Platform" and the
  84.20 is the store's negative share (store flash-sale loss), not product cost.
- Expected: wording for the "store share is negative" case (e.g. "Your flash-sale discount exceeded your
  profit; pay the difference").

### QA-DEC-008 — minor — Payment readiness counts the optional wallet check

**Status: FIXED** in `25382777` (verified in Chrome by the fixing agent).
- URL: `http://vendor.localhost:8000/admin/settings/payment-readiness`.
- Expected (decision #183): Apple Pay / Google Pay is optional and never counted → "3 of 8 done".
- Actual: "4 of 9 done" (5 need attention).

### QA-DEC-009 — minor — Admin "Add language" fails for every ISO code

**Status: FIXED** in `140044e1` (verified in Chrome by the fixing agent).
- URL: `http://localhost:8000/admin/localization/languages/create`.
- Steps: code `fr`, names, Save.
- Actual: "The Language code has already been taken." — all 184 ISO rows already exist (All ISO tab); the
  form never points to editing the existing row. Expected: pick from the existing ISO rows or a link to them.

### QA-DEC-010 — minor — Admin language edit: price required when only deactivating; Active state lost on error

**Status: FIXED** in `f69606d6` (verified in Chrome by the fixing agent).
- URL: `http://localhost:8000/admin/localization/languages/48/edit`.
- Steps: switch "Free for stores" off and "Active" off → Save.
- Actual: "The Price (USD) field is required." although the language is being switched off; after the error the
  Active switch is rendered ON again (submitted OFF). Seeded inactive languages (price 0, not free) can't be saved
  without inventing a price. (QA left French inactive with `is_free = 1`, before `0`.)

### QA-DEC-011 — minor — Vendor product edit summary shows "Markup % 0%"

**Status: FIXED** in `3662a243` (verified in Chrome by the fixing agent).
- URL: `http://vendor.localhost:8000/admin/catalog/products/13/edit`.
- Actual: Summary "Markup % 0%" while every country row has a 25 % markup (`store_products.markup` 25 %) and the
  prices 86.25 / 87.33 / 88.14 include it. Expected 25 %.

### QA-DEC-012 — minor — 404 page rail prices ignore the shopper's country

**Status: FIXED** in `7863d722` (verified in Chrome by the fixing agent).
- URL: `http://vendor.localhost:8000/account` (404) vs `/cart`, shopper country AE, currency SAR.
- Actual: speaker "Was SAR 327.49" (SA price incl. SA fixed shipping) on the 404 page, "SAR 323.44" (AE price)
  on the cart page in the same session. Expected: the same country everywhere.

### QA-DEC-013 — cosmetic — Pay before the card form is ready shows "Payment failed / Card error"

**Status: FIXED** in `33f7bc45` (verified in Chrome by the fixing agent).
- URL: `http://elora.localhost:8000/checkout`. Select Stripe and press Pay immediately.
- Actual: red toast "Payment failed — Card error". Expected: a field message such as "Enter your card details".

### QA-DEC-014 — cosmetic — Elora cart "Remove selected" confirm uses SweetAlert default purple

**Status: FIXED** in `ec8036b5` (verified in Chrome by the fixing agent).
- URL: `http://elora.localhost:8000/cart` → Remove selected. Confirm button is the library's purple, not the
  Elora accent.

## Not tested / limits
- Vendor staff without a given permission: no such QA account exists; permission edges limited to customer
  isolation (404 on another customer's order and notification) and validation edges.
- Item 16 "Approve" and bulk actions not executed (would add products to the QA store).
- Affiliate sign-up / subscription payment flow not re-run; records and balances recomputed instead.
- Live AI output (no provider key, as instructed).
- Order tracking "Live Tracking" bar: no shipped order for the signed-in shoppers.
- Notification centre true empty state (only "All caught up") and loading / error skeletons.
- Desktop 1440 not re-checked; dark / light checked on vendor panel pages only (storefronts have no dark mode).
- Lighthouse / PageSpeed not run (server timing only).

## Test data and settings left
- Elora order ORD-10001 (711.72 USD, Stripe test) and settlement ST-3003-2KE (84.20 + 2.74), ledger TX-88037.
- Vendor store `store_products.badge_ids`: oven `[]`, camera `[3]` (were null; same storefront result).
- French language: inactive again, `is_free = 1` (was 0); vendor `tenant_languages` row `fr` disabled.
- Weight switch, affiliate settings, panel theme and theme previews restored; carts emptied; notifications of
  qa-be-shipcheck marked read, one of qa-be-shopper read; storefront language pick `en` on all three stores.
