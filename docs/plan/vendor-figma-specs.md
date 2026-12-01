# Vendor panel — Figma build specs (Tenant Panel 12:10147)

File `2wXSYbP5gQSJHiVQWJJpSf`. Read from the client page **12:10147 "Tenant Panel Layout"** (read-only) on 2026-12-01.
Companion to `vendor-figma-audit.md` (inventory, VEN mapping, kit 191:30163) — this file is the per-page build sheet.
Screenshots: `docs/plan/figma-audit/vendor-<name>-<desktop|mobile>.png` (1x, full frame).
New design work for this spec lives on our page **60:10147 "Vendor Panel (new screens)"** (§4).

## 1. Shell (desktop 1440, from Dashboard 12:11267)

| Part | Value |
|---|---|
| Frame | 1440 wide, page bg **#F3F3F3** |
| Sidebar (`Frame 380`) | **236 × 780** (full height in code), white #FFFFFF, no border/shadow, V auto-layout gap 32, padding 24 top/bottom, 0 sides |
| Logo lock-up | 152 × 40 at x 42: mark 39 × 40 + word mark 105 × 24, gap 8 (images, `resources/images/vendor/brand/`) |
| Nav list | 11 items × **48 h**, gap **2**, width 236. Item = 8 px marker bar + 216 px pill, gap 12 (active) / 8 |
| Item idle | marker #FFF1E6 (`brand-color/primary/50`) r right; icon 24 #5E5E5E; label Outfit Regular 16 #5E5E5E (`sidebar/Unselected tab/*`); padding 0 16 |
| Item active | marker #FD6F04; pill #FD6F04 (`brand-color/primary/500`) running to the right edge, r 24 on the start side; icon + label #F5F5F5 Medium 16 (`sidebar/Active tabs/*`) |
| Item hover | pill #FFF1E6 (the hidden `Rectangle 2` layer), label stays #5E5E5E |
| Items (order) | Dashboard · Today's chances · Products · Orders · Customers · Your Store · Ads & Marketing · Analytics · Request product · Partner Program · Settings |
| Store card | 220 × 80 at x 8, #F5F5F5 (`brand-color/Neutral/Base`), padding 16/12, gap 24: avatar 48 circle #080808 + "Megz Store" Semibold 16 #0B0B0B + "Vendor Workspace" Regular 12 #363636 (`text/sub`); logout-03 icon 24 #5E5E5E |
| Top bar (`Frame 379`) | x 236, **1204 × 74**, white, padding 12/24, items space-between |
| Country select | 261 × 48 #F5F5F5 r8 padding 8, flag + "Select your country" + chevron 24 |
| Search | **382 × 48** #F5F5F5 r8 padding 8/16 gap 8, search-01 24 + "Search" 16 #5E5E5E (General Sans in Figma → Outfit) |
| Right cluster | 344 wide gap 45: bell box 40 × 40 #F5F5F5 r8 · dark-mode box 40 × 40 **#0B0B0B** r8 (moon icon #F5F5F5) — gap 8 — store menu 211 × 50 **#E7E7E7** r8 padding 4/12 (avatar 34, name 16 Semibold, sub 12, chevron) |
| Content column | x 260 → **1156 wide**, left/right gutter **24**, starts y 90–106 (16–32 under the top bar). Max content width 1156 at 1440 (fluid below) |
| Section gap | 32 (dashboard), 24 (list pages: header → KPI → table), 20 (card grids) |
| Page header (`Frame 28`) | 1156 × 73, H space-between: title **Outfit Bold 32 #0B0B0B** (`text/main`) / 48 lh + sub **Regular 14 #787878** (`brand-color/Neutral/300`), gap 4; actions right |
| Grid | KPI row: 4 × **271 × 145**, gap 24 (3 × 369 × 127 on Requests). Card grids: 3 × **369**, gap 24 (products) or 2 × **566**, gap 24 (opportunities). Chart rows: 684 + 448 or 2 × 566, gap 24 |

### Mobile shell (375, iPhone 13 mini frames)

| Part | Value |
|---|---|
| Page bg | **#FFF5F3** |
| Header | black #000000, 375 wide, bottom radius **24/24**, V gap 16: status bar 44, toolbar row 343 × 40 (menu box 38 #262626 r8 · logo 153 × 40 · right icons 84 × 38), title block padding 0 16: title **Bold 24 #F5F5F5** + sub Regular 11 #A3A3A3; optional primary CTA 343 × 56 inside the header. Height 218–294 |
| Gutter | 16 (content 343 wide) |
| KPI row | 271 × 145 cards, gap 12, horizontal swipe (overflow beyond 375) |
| Tables | become 343 wide white **r12** cards (179/175 h), label 12 #A3A3A3 / value 14 #0B0B0B pairs |
| Bottom nav (`Nav bar mobile` 12:11131) | 375 × 90, padding 0 16, gap 12: white pill 259 × 72 r80 (Dashboard / Analytics / Appearance / Finance, 10 px labels, active = #FD6F04 blob 70 × 64 r102) + black store button 72 × 72 r80 ("Store" 14 #F5F5F5) |

### Tokens (get_variable_defs on 12:11267 / 12:15191)

| Token | Hex | Use |
|---|---|---|
| `brand-color/primary/500`, `CTA/BG-default`, `CTA/Text-secondary`, `CTA/Decondary-stroked`, `Actions/Icon/Secondary` | #FD6F04 | primary, active item, outline buttons |
| `brand-color/primary/50` | #FFF1E6 | sidebar markers / hover, Processing pill bg |
| `text/main`, `brand-color/Neutral/900` | #0B0B0B | titles, values |
| `brand-color/Neutral/800` / `600` | #171717 / #262626 | dark cards text, mobile menu box |
| `text/sub` | #363636 | sub text in store card |
| `brand-color/Neutral/300` | #787878 | subtitles, labels; `CTA/BG-Disabled` |
| `text/side-Not-selected`, `sidebar/Unselected tab/*`, `Actions/Icon/unselected` | #5E5E5E | idle nav, search placeholder |
| `brand-color/Neutral/200` | #A3A3A3 | KPI note, table body text |
| `brand-color/Neutral/100` | #C1C1C1 | input placeholder, pager outline |
| `brand-color/Neutral/50` | #F0F0F0 | table row lines |
| `brand-color/Neutral/Base`, `CTA/Text`, `CTA/Icon`, `text/side-selected` | #F5F5F5 | search / filter fill, text on primary |
| `Icon/icon-default` / `Dark` | #161616 / #141B34 | icons |
| `brand-color/success/50 / 600 / 700` | #E6FEE6 / #04DA00 / #03AA00 | Delivered / Active pill, +% |
| `brand-color/Warning/50 / 500` | #FEFAE6 / #F0C800 | Pending pill |
| Shipped (not tokenised) | #E6E7FE / #424AFF | Shipped pill |
| Other literal colours | #E7E7E7 store menu · #E2E2E2 country chip · #1A1A1A / #151515 / #191919 dark promo cards · #8804D0 "Already added" + Create your Ad · #FD0404 discount pill · #D9D9D9 image placeholder · #F4F4F4 light price box · #888580 card subtitle / pager text · #111111 card title · #E00000 required star · #F8F8F8 zebra |
| `Dimentions/#2…#40` | 2 4 8 12 16 20 24 32 40 | spacing scale; `gap` = 4 |
| `font-family` | Outfit | weights `Regular` 400 · `Medium` 500 · `Semi-Bold` 600 · `Bold` 700 |

**Type scale used:** 48 Bold (Analytics page title) · 32 Bold (page title, KPI value, product name) · 24 SemiBold #111111 (card title) / 24 Bold (price) · 20 Regular (tabs idle) · 16 Medium (buttons, nav active) / Regular (nav, card sub #888580) · 14 Regular (labels, table cells) · 12 Regular (notes, small labels) · 11 (chart legend).

**Radii:** buttons `Component 1` square on the board (12:40267) but **r12** on page instances (56 h) and r8 in pagers / popups · cards r12 (KPI, table card), r16 (chart cards, price boxes, notification inner), r24 (form card, notification list card, dark promo cards, opportunity card) · pills r38 (tabs), r40/r50 (status, chips) · inputs r8 (search/filter) / r12 (form fields).

**Shadows:** none on cards, sidebar or top bar. Only effect in these frames: GLASS blur 4 on the "Cheaper than market" chip (white @20 %). Code: no box-shadow on panel cards.

**Buttons (page instances of `Component 1`):** Primary #FD6F04 / text #F5F5F5 Medium 16, padding 16/24, gap 4, icon 24 (add-square / download), 56 h r12; Secondary = white + 1 px #FD6F04, text #FD6F04; Purple variant #8804D0 (Create your Ad). Hover #E66504, pressed #8B3D02, disabled #787878.

## 2. Pages

Shared list-page pattern (Orders, Customers, Requests): page header → KPI row → table card.
**Table card** (`Frame 75`): white r12, padding 16, V gap 27 — header row (title SemiBold 24 #111111 + sub Regular 16 #888580; right: search 313 × 48 #F5F5F5 r8 + filter button 56 × 48 #FD6F04 r8) → rows 48 h (header #F5F5F5 with 1 px #F0F0F0 bottom; body white / zebra #F8F8F8; cells padding 8, text 14 #A3A3A3, lead cell 12–14 #0B0B0B) → footer: "Show 12 of 109 result" 14 #888580 + pager (Previous 90 × 32 outline #C1C1C1 r8 · pages 24 px · Next 69 × 32 #FD6F04 r8).

### 2.1 Dashboard — 12:11267 (1440 × 5594) / mobile 12:18171
Sections (V gap 32):
1. **Welcome** — header "Welcome back, Megz store" Bold 32 + sub; actions Customize store (secondary) / View store (primary). Hero card 1156 × 404 r24 image-fill (cropped bg) padding 16: left copy 426 w ("Your store is full of products", "8,214 active products", 3 ticks, "view all products" + "All Categories"), right **Store Power** ring 232 circle 2 px #FD6F04 "94%" + 4 health chips (Domain Ready · Payment · Inventory "2 low" · Profit $ 2,356).
2. **Your store's performance** — header + period select ("12 Months"); KPI row 4 × 271 × 126 (Orders 264 +12% · Average Order $112 · Outstanding $1,500 · Customers 196); charts row 275 h: Gross vs Collected bar chart 684 + side card 448.
3. **Pay banner** — 1156 × 120 #1A1A1A r16 padding 16: "8 orders wait to pay" + sub, primary "Pay now" 182 × 56.
4. **Selected winning opportunities** — header + See all; country select 294 × 54 #FD6F04 r8; 2 opportunity cards 566 (see 2.6).
5. **New in products** — header + See all; 3 product cards 369 × 562 (see 2.7).
6. **Successful advertisements** — header + "Advertising Library"; country select; ad cards row 536 h (video thumb, Tiktok · 30s chips, hook quote, "Successful in markets" flags, purple CTA "Add to store & create your Ad").
7. **Build your brand** — dark #151515 r24 1156 × 409, padding 24, copy 778 + 3-step illustration 330 ("1. Choose the product · 2. Personalize the identity · 3. We produce and package"), CTA "Start building your Brand".
8. **Live Store Preview** — #151515 r24 1156 × 461: preview of megz-store.nogrgr.com + "open"; quick-edit list (Select country · Change template · Changing colors · Banner editing · Edit Homepage · Add or edit the logo).
9. **Order a product** — #151515 r24 1156 × 235: copy + lottie 186; chips In progress / Added successfully; CTA "Order product".
10. **Partner Program** — #151515 r24 1156 × 397: invite link "nogrgr.com/invite/MEGZ24" + Copy, CTA "Invite a merchant"; stats 448 (Link visits 1,862 +22% · Registered traders 43 · Available reward $865 + Withdraw).
Mobile: black header with hero (Store Power ring) inside, r24 bottom; sections stack in 343; opportunity cards 230 wide swipe row (gap 12); pay banner full-bleed #1A1A1A with 343 × 40 CTA; bottom nav.
States: empty KPIs show 0 / "—"; no opportunities → TP/Empty state; promo cards always render.

### 2.2 Side nav — 12:25829 (236 × 839)
As §1 Sidebar; standalone frame shows 11 items, store card, padding 16 top/bottom on the wrapper. Grouped version (dropdowns): §4.

### 2.3 Notifications — 12:17282 (1440 × 1264) / mobile 12:24611
- Header: "Notifications" Bold 32 + "3 unread" + sub; primary "Mark all as read" 212 × 52.
- List card 1156 white **r24** padding 24, gap 12. Row 1108 × 107–113 padding 8/24, H space-between: unread row **#F5F5F5 r12** (title Medium 16 + "new" pill + body 16 #888580 + meta "product id: 969" 14 #888580), read row transparent; right "2 weeks ago" 14 #888580 + outline button "Mark as read" 135 × 38 r12 (unread only).
- Mobile: rows 311 × 150 #F0F0F0 r12 padding 8/12 in a white r24 card; button below text.
- States: empty = TP/Empty state "No notifications"; loading skeleton rows.

### 2.4 Order analytics — 12:16223 (1440 × 2372) / mobile 12:24731
1. Header: "Analytics" **Bold 48** + "download report" secondary 212 × 56.
2. Pill tabs 48 h gap 24 (r38): Orders analytics (active #FD6F04 Medium 16) · Customer Lifetime Value · Shipping Analytics · Product Profitability (idle #F5F5F5 / #5E5E5E 14). Mobile: swipe row.
3. Tab header "Order Analytics" Bold 32 + sub, period select right.
4. KPI 4 × 271 × 145: Gross Sales $2,500 · Collected $1,600 · Outstanding $900 · Average Order $162.
5. Row 275: Gross vs Collected chart 684 (legend 11, axis 12) + **Status Mix** donut 448 r16.
6. Row 292: 2 × ChartCard 566 r16 (Customer Momentum line chart; second chart).
7. **Monthly Performance** table card r12 (cols Month · Orders · Paid · Gross · Collected · AVG Order; 12 rows).
8. Status table card 412 h (Status · Orders · Proportion · Share; Paid / Pending / Processing / Cancelled; footer "366 total orders across 4 statuses").
Mobile: charts stacked 343; tables keep header row and scroll horizontally inside a 375 white r12 card.

### 2.5 Customer lifetime value — 12:16815 (1440 × 2093) / mobile 12:25310
Same template as 2.4 (CLV tab active). KPI: Customers 120 · Buyers 109 · Repeat Buyers 56 · Average Lifetime $162. Row 532: **Top Customer Spend** list 684 r12 (Customer · Orders · Spend, 7 rows) + side chart 448 r16. Full-width Customer Momentum chart 1156 × 275. **Customer Ranking** table (Customer · Orders · Paid · Total spend · Collected · AVG Order · Last order; header row #FD6F04 with white text on this frame) + "Showing 8 top customers by lifetime value".

### 2.6 Today's changes (Today's chances) — 12:12050 (1440 × 5751) / mobile 12:18958
- Header: "Welcome back, Megz store" + country chip 294 × 54 #E2E2E2 r8 ("Select your country" 20).
- Grid: 2 columns × **566**, gap 24, rows gap 20; 12 cards + pager.
- **Opportunity card** 566 × 891: image area 566 × **256** #D9D9D9 (cover image) r24 top, overlays "Already added" #8804D0 r50 + "Cheaper than market by 24%–34%" glass chip; body white r0/0/24/24 padding 16 gap 16: tag chips (electronics #3B82F6 @10 · rising #FD6F04 @10 · Low competition #03AA00 @10, r24, 14) → name Bold 32 + desc 14 #787878 → "The best markets for this opportunity" Medium 16 + 9 flag chips → 4 stat tiles 90 × 82 r16 (Opp. Score 96 · Est. Profit +25% · competition Low · Product status Hot) → 3 price boxes 173 × 110 r16 (#F4F4F4 ×2: YOUR COST $94.00 / BELOW MARKET; #171717 compared with major stores) → 2 option tiles 255 × 60 white 1 px #C1C1C1 r12 → CTA 534 × 56 #8804D0 r12.
- Mobile: header with country chip; cards 346 × 366 stacked (gap 12).
- States: "Already added" disables the CTA; empty list → empty state; pager.

### 2.7 Products — 12:12968 (1440 × 4737) / mobile 12:21178
- Header "Welcome back, Megz store" + search 329 × 48 #E7E7E7 r8.
- Tab row 60 h: pill tabs Products (active, 24 Medium, 176 × 60) · Own products · Categories (20 Regular #5E5E5E on #F5F5F5, r38) + primary "Add product" 222 × 56.
- Grid 3 × **369**, gap 24, row 601 h, rows gap 20; 6 rows + "Show 12 of 109 result" pager.
- **Product card** 369 × 601: image **369 × 256** #D9D9D9 (non-square, cover) with "Already added" / "Cheaper than market" chips; body white padding 16 gap 16: name **Bold 32** + desc 14 #787878 (115 h block) → price row: dark box 185 × 110 #191919 r16 ("Cost to your customer's door" 12 #C1C1C1 / **$ 94.00 Bold 24 #FD6F04** / "Product + International Shipping") + light box 144 × 110 #F4F4F4 r16 ("Average Cheaper than market" / 24%–34% / "Through global stores") → CTA 337 × 56 r12 (#FD6F04 "Add to store & create your Ad", or #8804D0 "Create your Ad" when already added).
- Corrected image variant: §4 (296:39553 desktop, 296:39579 mobile; square, contain).
- Mobile: header CTA "Add product" 343 × 56; tabs; cards 343 × 269 (horizontal layout: image left).

### 2.8 Owner products ("New in products") — 12:13819 (1440 × 2796) / mobile 12:21874
Header "New in products" + primary "Add product" 222 × 56. Same product card grid as 2.7 (4 rows × 3). Mobile: same as 2.7 without tabs.

### 2.9 Categories (inner) — 12:14465 (1440 × 3068) / mobile 12:22248
Header: category name "Electronics" Bold 32 + sub; actions **Add product** (primary 222 × 56) + **Add category** (secondary outline 222 × 56), gap 16. Product card grid as 2.7 (4 rows). Mobile header holds both buttons (343 × 56 row).

### 2.10 Inventory (Own products) — 12:17880 (1440 × 2746) / mobile 12:23071
Header "Own Products" + "Manage tenant-scoped products" + primary "Add product" 212 × 56; product card grid as 2.7 (4 rows). Mobile adds KPI stack: primary KPI 343 × 123 **#FD6F04** (Products 756, value 48) + 2-up card 343 × 159 (Active · Featured 0).

### 2.11 Orders — 12:15191 (1440 × 1264) / mobile 12:23476
- Header "Orders" + "download report" secondary.
- KPI: Orders 109 · Paid 84 · Processing 25 · Collected $1,500 (271 × 145, illustration 38–72 px end).
- Table "Order Queue" / "109 orders matched the current filters": columns (width) **Order 196** (product thumb 34 + name 12 dark) · **Customer 170** · **Value 134** · **Commission 85** · **Status 134** (State pill r40 24 h) · **Gateway 136** · **Placed At 136** ("SUN, 15 Nov,2026") · **Actions 134** (kebab / view). 12 rows/page.
- Filters: search + filter icon button → filter panel (status, gateway, date).
- Mobile: KPI swipe row, "Order Queue" + search 343 × 48, order cards 343 × 179 white r12 (title 16 + Name / Date / Value / Status / Gateway / Commission pairs).
- States: Pending #FEFAE6/#F0C800 · Processing #FFF1E6/#FD6F04 · Delivered #E6FEE6/#03AA00 · Shipped #E6E7FE/#424AFF; empty = "0 orders matched" + empty state.

### 2.12 Customers — 12:15544 (1440 × 1264) / mobile 12:23838
KPI: Customers 109 · Active 84 · Buyers 25 · Avg Lifetime $1,500. Table "Customer List": **ID** (#12055625669988, 12) · **Customer** · **Contact** (+201234567890) · **Orders** · **Status** (Active pill) · **Lifetime Value** · **Last Order** · **Actions**. Mobile cards 343 × 175.

### 2.13 Requests — 12:15910 (1440 × 1264) / mobile 12:24211
Header "Manufacturing Requests" + download report (secondary) + **Add Request** (primary), actions 448 wide. KPI 3 × **369 × 127**: Total Requests 109 · Pending 84 · Completed 25. Table "Your Requests" / "5 requests found.": **Product** (thumb + name) · **Qty** · **Admin Notes** · **Status** (Pending / Processing / Completed) · **Last Order** · **Actions**; table card 474 h (5 rows). Mobile: KPI swipe (270 × 127), cards 343 × 175 with pager.

### 2.14 Add request — 12:16096 (1440 × 1264) / mobile 12:24527
Header "New Manufacturing Request" + sub (no actions on desktop). Form card 1156 white **r24** padding 24 gap 24, 2 columns × 542 gap 24:
- Row 1: **Product name*** (TP/Field 542 × 73: label 14 #787878 + star #E00000, input 48 #ECECEC r12) · **Quantity** (number, "0").
- Row 2: **Description*** textarea 542 × 248 ("Add any specifications, …") · **Link to Existing Product** — search 542 × 48 #F5F5F5 r12 + result list #F0F0F0 r16 (rows 45 h padding 12/16, r12, selected row white).
- Actions: desktop Back (secondary) + Submit Request (primary) in the header area; mobile header row 375 × 56 (Back · Submit Request) + full-width "Submit Request" 295 × 52 r12 at the end of the card.
- States: required errors (TP/Field Error), submit loading, success toast.

## 3. Screenshot index

`docs/plan/figma-audit/vendor-{dashboard,side-nav,notifications,order-analytics,clv,todays-changes,products,owner-products,categories,inventory,orders,customers,requests,add-request}-{desktop,mobile}.png` (side nav desktop only).

## 4. New frames on 60:10147 (2026-12-01)

All inside section **291:38946** "Vendor Panel / Grouped side nav, image fixes, large modal (2026-12-01)" (x 14800, y 1200). Colours are bound to collection **191:30110** "Vendor · Tenant Panel", which now has a **Dark** mode (mode id `291:0`; values = `resources/css/tokens/vendor.css` `.dark`: page #0B0B0B, surface #161616, subtle #1F1F1F, soft #2B1B0E, text #F5F5F5 / body #D4D4D4 / muted #8A8A8A, row #2A2A2A). Icons are instances of the client icon components (home-04 1:14549, analytics-01 12:10348, dashboard-square-01 12:10326, package 1:71148, product-loading 12:10356, store-02 12:10334, megaphone-02 12:10341, settings-01 12:10362, logout-03 12:10368); Finance uses our new `icon/wallet-01` **292:39442** in the same stroke style. Buttons are client `Component 1` (12:40267) instances.

| Node | Name | Notes |
|---|---|---|
| 292:39318 | VNav components (board) | holds the 3 sets below + wallet icon |
| **292:39379** | `VNav/Item` (set) | 236 × 48: 8 px marker + start-rounded pill r24, icon 24, label 16, chevron 16. Variants: Default 292:39319 · Hover 292:39328 · Active 292:39337 (leaf) · Group closed 292:39346 · Group open 292:39357 · **Group active** 292:39368 (contains the current page: marker #FD6F04, pill brand/soft, label/icon/chevron #FD6F04 Medium). Props: Label, Icon (swap) |
| **292:39404** | `VNav/Child` (set) | 236 × 40: 44 px indent with 1 px guide (border/row) at x 31, dot 6 + label 14, optional count badge. Default 292:39380 · Hover 292:39388 · Active 292:39396 (brand pill r20, white Medium). Props: Label, Badge, Count |
| **292:39437** | `VNav/Rail item` (set) | 80 × 48 icon-only: Default 292:39405 · Hover 292:39413 · Active 292:39421 · Group active 292:39429. Prop: Icon |
| **292:53124** | Side nav — grouped dropdowns / Expanded / Light | 236 wide, padding 24/0, gap 32: logo → 9 groups (gap 2) → store card 220 × 80. Catalog open (Group active) with 9 children, "Own products" active |
| **292:53355** | … / Expanded / Dark | same frame, explicit mode Dark on 191:30110; white word mark |
| **294:39296** | … / Collapsed rail + flyout / Light | rail 80 (mark only, Catalog = Group active, expand toggle 40 × 40 r8 at the bottom) + flyout 260 white r12, 1 px border/row, shadow 0 8 24 @8 %, title SemiBold 14 + children. Hover/focus opens, click pins, Esc / 200 ms pointer-leave closes |
| **294:39494** | … / Mobile drawer / Light | 375 × 812: page behind, scrim #0A0A0A @50 %, drawer 304 wide r 0/24/24/0, header (logo + 40 close r8), scrolling group list (Sales open, Orders active, Returns badge 2), store card r12 pinned at the bottom |
| **296:39552** | Image fixes — corrected card variants (board) | before/after note + demos |
| **296:39553** | `VCard/Product — square image (desktop)` | 369 wide r24: media **1:1 369 × 369**, image **object-contain, 100 % width and height** on #F5F5F5; chips overlay (Already added #8804D0 top-start, "Cheaper than market" dark glass top-end); body as client card (name Bold 24, price boxes, CTA 56 r12). Props: Name, Already added |
| **296:39579** | `VCard/Product — square image (mobile)` | 343 row r16: media 120 × 120 r12 contain + name / price / CTA Small |
| **296:39634** | `VCard/Theme preview — full-width image, hover auto-scroll` (set) | Default 296:39592 · Hover (scrolled) 296:39613. 369 r24, viewport 4:5 (460) overflow hidden, screenshot width 100 % / height auto / top. Hover + focus-visible: translateY to −(imgH − vpH), duration clamp(4 s, imgH/300 s, 9 s) linear; leave 600 ms ease-out; reduced motion static; touch → Preview. Props: Name, Active |
| **297:39624** | `TP/Modal — Large (960)` | 960 r24 white, shadow 0 24 64 @12 %; sticky header (padding 24/24/16, title SemiBold 24 + 14 #787878, 32 circle close) → filter pills r38 → body 3 columns gap 24 (scrolls, max-height calc(100vh − 64)) → sticky footer (1 px border/row top, note 14 muted, buttons r8 48 × 200, primary first). Open: fade + scale .98 → 1, 200 ms; reduced motion fade only |
| **297:39724** | Large modal (960) — Desktop 1440 / Light | panel behind + scrim #0B0B0B @50 %, modal centred (top ≥ 32) |
| **297:39806** | Large modal (960) — Mobile 375 bottom sheet / Light | < 640 px: sheet from y 64 (max 92vh), top r24, handle 40 × 4, single column, sticky stacked full-width buttons |
| 291:38947 | Assets | demo images uploaded from `resources/images/demo/*` and `central/themes/*`, brand mark/word marks (no ComfyUI needed) |

### Grouped side-nav structure (from `config/navigation/vendor.php`)

| Group (icon) | Children |
|---|---|
| Dashboard (home-04) | Overview · Store setup (onboarding) |
| Analytics (analytics-01) | Orders analytics · Customer lifetime value · Shipping analytics · Product profitability · Returns analytics |
| Catalog (dashboard-square-01) | Today's chances · All products · New products · Own products · Categories · Inventory · Badges · Product sort · Edit requests |
| Sales (package) | Orders · Returns · Refunds · Customers · Subscribers |
| Requests (product-loading) | Product requests · Manufacturing · Brand requests · Change requests (count badges) |
| Store design (store-02) | Themes · Home by country · Custom theme · Page builder · Banners · Pages · Appearance · Mobile app |
| Marketing (megaphone-02) | Coupons · Flash sales · Ad studio · Partner program |
| Finance (wallet-01) | Subscription · Invoices · Purchases · Settlements · Payouts |
| Settings (settings-01) | Account · General · Currencies · Languages · AI translation · Selling countries · Domains · Payment gateways · Translations · Return policy · Email templates · Mail · Tracking · Compliance · Staff · Roles · Audit log · Notifications (+ UI kit, internal) |

Behaviour: the group holding the current route renders **Group active** and is open on load; other groups toggle open/closed on click (chevron rotates 180°, 200 ms; children height transition 200 ms ease-out; reduced motion: instant). Several groups may be open; state per group kept in localStorage. A group whose children are all hidden by permissions is not rendered; a group with one visible child renders as a leaf. Collapsed rail (1024–1279 or user toggle): icons only, flyout on hover/focus. < 1024: drawer (focus trap, Esc closes, scrim click closes, swipe-to-close towards the start edge). RTL: marker and pill radius mirror, guide line on the right.
