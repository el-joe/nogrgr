# Vendor panel redesign: build plan

Date 2026-12-01. Owner: Tech Lead. Inputs:
- `docs/plan/vendor-ba-analysis.md` (old logic and nogrgr status; referred to as **BA** below);
- `docs/plan/vendor-figma-specs.md` (Figma specs from the designer; referred to as **SPEC** below);
- `docs/plan/vendor-figma-audit.md` (Figma nodes → VEN rows).

Figma: Tenant Panel Layout **12:10147** is the client's design and is implemented exactly (decision #101). 60:10147 is only for screens that 12:10147 does not have.

## Rules for every batch
- One agent per batch, max 2 agents in parallel. Work on `main`. Commit at the end of each batch: `feat(vendor-panel): B<n> …` + trailer.
- Layers: thin controller → FormRequest → DTO → Service → Repository (+Contract) → Model. Enums for every status/type. No Livewire. Blade + Tailwind v4 + vanilla JS / Alpine. Every CSS/JS file is a Vite input. No inline script/style (JSON islands allowed).
- Every route has `permission:<key>,vendor` (keys as in `config/navigation/vendor.php`). Central rows with `tenant_id` use the tenant scope.
- Money: USD integer minor units via `App\Shared\Money\Money`, figures from `Commerce\Pricing` / Reporting only. Views never do arithmetic.
- ar/en + RTL, dark/light, desktop **and** phone (Figma mobile frame for each page). Images use `object-contain` at 100% × 100%.
- States: empty, loading (skeleton), error (retry) on every list, card grid, chart and widget. No placeholder copy (`NoPlaceholderContentTest`).
- Before commit:
  1. `vendor/bin/pint --dirty`;
  2. Larastan on the touched module;
  3. the batch's own Pest files: `php artisan test --parallel --processes=12 --filter=…` under flock;
  4. a Claude-in-Chrome pass on `*.localhost:8000` with a QA vendor account (own tab): desktop 1440 and 1920, phone 375, LTR and RTL;
  5. update the `05-page-coverage.md` rows.
- Code first, then one test cycle per batch. The orchestrator runs the full suite.
- Pages that already exist are **reskinned and completed, not rebuilt**. Keep the routes, services and tests, and swap the markup to the B2 kit. Fill the logic gaps named in BA §1.3 / §2.2.

---

## B1: Panel shell (Figma side menu 12:15498 / 12:25829, top bar 12:15522, mobile nav 12:11131)

**Root cause of the big left/right gaps.**
- `components/vendor/layout.blade.php` wraps every page in `mx-auto max-w-[1156px]`. 1156 is the Figma content width at a 1440 frame (1440 − 236 sidebar − 2 × 24 gutters).
- On wider screens the content stays 1156 wide and is centered, so the gap on each side grows. At 1920 that is about 240 px a side.
- Pages then add their own caps: `products/edit` 640 px, `requests/create` `max-w-3xl`, dashboard `_opportunities` / `_new-in` 700 px, invoice 720 px.

**Fix** (decision #158):
- The content is fluid: `w-full`, 24 px gutters (16 px below 640), no `mx-auto` cap.
- A safety cap of 1680 px applies only above 2000 px viewports. The 1440 Figma width stays pixel-identical.
- Page-level caps are removed, except on forms that Figma draws narrow. For those, SPEC gives the width, and the form sits at the start (inline-start), not centered.

**Files**
- `app/Modules/Platform/resources/views/components/vendor/{layout,sidebar,topbar}.blade.php`, new `components/vendor/bottom-nav.blade.php`.
- `resources/css/panels/vendor-shell.css` (split the sidebar rules into `resources/css/panels/vendor/sidebar.css` and `topbar.css`, imported by `vendor.css`).
- `resources/js/vendor/shell/sidebar.js` (new Vite input or imported by `vendor.js`).
- `config/navigation/vendor.php`, `app/Shared/Navigation/PanelShell.php`.

**Side nav**
- Groups follow the Figma order (SPEC §side-menu). Each parent is a **collapsible dropdown** (button `aria-expanded`, `aria-controls`; chevron rotates; height animation; respects reduced motion).
- The active group opens on load. Several groups can be open at once.
- Open state per staff member in `localStorage` (per-viewer convenience only, wrapped in try/catch).
- Collapsed 76 px icon mode: hovering a group shows a flyout. Phone: drawer + scrim.
- Badges: `setup` (open checklist steps), `vendor-requests` (unread), notifications.
- `PanelShell` gains `group` metadata; the nav config gets `type => 'group'`. No route or permission changes.

**Header**
- Search, store switcher / "view store" (external), language, theme toggle, notifications dropdown (latest 8, mark all read, Reverb), user menu. As in 12:15522.

**Phone**
- Figma top bar plus the **bottom nav**: Dashboard / Analytics / Appearance / Finance + Store (12:11131).
- `#FFF5F3` canvas below 1024 px.

**Tests**
- `tests/Feature/Vendor/Shell/VendorShellTest.php`:
  - the layout renders without a max-width cap class;
  - groups render with `aria-expanded`;
  - items are hidden without permission;
  - the active group is open.
- Architecture: no `max-w-[1156px]` under vendor views.

**Done when**
- At 1440 the shell matches Figma.
- At 1920 / 2560 the content fills the space with 24 px gutters.
- Groups collapse and expand in LTR and RTL, and with the keyboard.
- Phone drawer and bottom nav work.

---

## B2: Blade component kit (`x-ui::*`, `resources/views/components/ui`)

Several pieces exist (`datatable`, `checkbox`, `radio`, `switch`, `select`, `input`, `phone`, `textarea`, `file-upload`, `image-upload`, `modal` sm–xl, `tabs`, `badge`, `button`, `empty-state`, `skeleton`, `filters-bar`, `kpi-card`, `chart-card`, `status`). The batch restyles them to the Figma component board **12:40266** (buttons 12:40267, radius 0, S40/M48/L56; pills 12:40334 / 12:40366; dropdown 12:40345; KPI 12:40706; toggles 12:40408) and adds the missing ones:

| Component | Work |
|---|---|
| `table` / `datatable` | Yajra server-side; toolbar slot (search, filters, export); row actions; selectable rows (header checkbox); mobile card fallback (`data-label`); skeleton rows; empty/error rows |
| `checkbox`, `radio`, `switch` | Figma toggles; label + hint; disabled |
| `select` | Select2 (single, multi, ajax source, tags), RTL, dark |
| `input`, `textarea`, `phone` | `phone` = intl-tel-input, visitor country preselected, hidden E.164 + region |
| `upload` | drag-drop, preview (`object-contain`), progress, remove, multiple, size/type errors |
| `form` + `form-section` + `form-actions` | form layout: 2-column grid on desktop, 1 column on phone, sticky actions on phone, validate-on-blur hook |
| `modal` | new `size="2xl"` (1140) and `full`; **large modal** = sticky header/footer and a scrolling body; bottom sheet on phone |
| `tabs` | underline + pill variants; URL hash sync; scrollable on phone |
| `badge`, `status` | status pills driven by enums (`->tone()`, `->label()`) |
| `button`, `icon-button` | Figma variants |
| `empty-state`, `skeleton`, **`error-state`** (new, retry button) | |
| `filters-bar` | chips, Select2 filters, date range, reset |
| `kpi-card` (stat card) | value, trend pill, sparkline slot |
| `chart-card` | ECharts/Chart.js as already used in Reporting, with loading, empty and error states |
| **`product-card`** (new) | **aspect-square** media box, image `w-full h-full object-contain`. Slots: badges, price (Money), actions. Replaces the four page-local cards (`products/_card`, `products/_new-card`, `own/_card`, `opportunities/_card`) |
| **`theme-card`** (new) | full-width preview image in a fixed-ratio frame; on hover/focus the tall screenshot **scrolls top → bottom** (CSS `object-position` / translate transition, duration based on height; reduced motion = no scroll); active badge, actions |

- Kit page: `vendor.ui-kit` (already routed, `vendor.ui-kit.view`) shows every component in every state, LTR/RTL, light/dark.
- Tests:
  - `tests/Feature/Vendor/UiKitPageTest.php` (renders every component);
  - `tests/Unit/View/Components/ProductCardTest.php` (aspect-square + object-contain classes);
  - `ThemeCardTest.php`.
- Done when the kit page matches 12:40266, and the four page-local product cards are deleted and replaced.

---

## B3: Dashboard + Notifications

| | Dashboard (12:11267 / m 12:18171) | Notifications (12:17282 / m 12:24611) |
|---|---|---|
| Routes (exist) | `vendor.dashboard` (dashboard.view) | `vendor.notifications.*` (notifications.view) |
| Code | `Platform/Http/Controllers/Vendor/DashboardController`, `Services/Dashboard/VendorDashboardWidgetService`, views `vendor/dashboard*` | `Notifications/resources/views/vendor/{index,_row}` |
| Work | Figma layout: hero + "store power" ring from `SetupProgressData`; KPI row (BA §3.3 figures from Reporting, Money); gross vs collected chart; status donut; latest orders; top customers / products; pay alert; partner; opportunities; new-in (product-card); AI ads; store preview by country. Period enum `DashboardPeriod`. Each widget loads on its own with skeleton and error. "Complete your store now" CTA (12:40689) while setup is < 100 % | List with filters (all / unread / type), mark read, mark all read, open (link resolver), infinite paging, live prepend via Reverb, empty state |
| Tests | `DashboardPageTest` (renders for a new store with no data: all empty states; figures use Money; permission 403) | `VendorNotificationsPageTest` (filters, mark read, cross-tenant id → 404) |

Backend data (done, 2026-12-01): dashboard view gets `$health` (StoreHealthData), `$performance` (+ `topCustomers`, `topProducts`, `profit`), `$productRequests`, `$widgetUrls` (`vendor.dashboard.widget/{health|performance|owed|opportunities|new_in|storefront|requests}` JSON); opportunities rail carries `insight`. Notifications: `$counts`, `$states`, `vendor.notifications.counts`, data rows carry `item`. Full lists in the controller docblocks.

## B4: Order analytics + CLV + Today's chances

- **Analytics** (`vendor.analytics`, analytics.view; tabs `VendorAnalyticsTab::Orders|Clv`):
  - Orders tab (12:16223 / m 12:24731) and CLV tab (12:16815 / m 12:25310);
  - cards, charts and tables exactly as BA §3.2;
  - data from `VendorAnalyticsService` / `ClvAnalytics` (60 s tenant cache key with the ParallelTesting token in tests).
- **Today's chances** (`vendor.catalog.opportunities.*`, catalog.products.view; 12:12050 / m 12:18958):
  - margin ranking, velocity and saturation context (BA §3.2);
  - product-card grid;
  - **select-markets modal** (12:14756) and the "already added" state (12:14923), using a large modal + Select2 countries;
  - create-flash-sale action.
- Tests:
  - `VendorAnalyticsTabsTest` (both tabs, JSON data endpoints, export);
  - `OpportunitiesRankingTest` (ordering by margin; velocity buckets 0–30 / 30–60 days);
  - `SelectMarketsTest`.
- Backend data (done, 2026-12-01): analytics view gets `$tabs`, `$periods`, `$period`, `$summaryUrl` (`vendor.analytics.summary`, `?period=7d|30d|90d|12m`), summary 60 s cache, orders `orders_vs_paid` chart + `breakdown` status table, CLV `insights`. Today's chances: margin ranking, `insight` per row (OpportunityInsightData), `$countryOptions`, `$dataUrl`.

## B5: Products (central + markup) + Own products

- **Products** (12:12968 / m 12:21178; shipping modal 12:16200; AI social modal 12:15119):
  - Yajra list with filters search / status / stock / category / image search / sort;
  - toggle active and featured;
  - "New products" list + preview + add;
  - edit page (markup per variant, price list per country, AI price);
  - modals as large modals.
  - Pricing only through `Commerce\Pricing` (`ORDER_FORMULAS.md` §1).
- **Own products** (12:13462; form 12:17411 / m 12:22819):
  - list (cards / table toggle per SPEC);
  - form: sections, variants, countries (`NULL` all / `[]` none / ids), upload, intl, Select2 categories / badges.
- Permissions:
  - `catalog.products.view` / `.manage`;
  - `catalog.own-products.view` / `.manage`.
- Tests:
  - extend the existing product / own-product feature tests for the new filters;
  - `OwnProductCountriesRuleTest` (null / empty / ids);
  - `ProductMarkupPricingTest` (Pest, invariant `platform_profit + vendor_profit = order_grand_total`).

- Backend data (done, 2026-12-01, decision #161): products index gets `$counts` {total, active, featured, low_stock, out_of_stock}, `$statusOptions`, `$stockOptions` (StockFilter), `$sortOptions` (StoreProductSort), `$dataUrl`, `$imageSearchUrl` (POST photo → `{ids, matches}`; list reloads with `image_ids[]`); data rows carry `meta` {name, sku, image, door_price, door_country, margin_percent, below_market, stock, low_stock, is_active, is_featured, sold, edit/shipping/active/featured urls}. Own products index / section get `$counts`, the three option lists and `$dataUrl`; own rows carry `meta` (table toggle). Full lists in the controller / DataTable docblocks.

## B6: Inventory + Categories

- **Inventory** (12:17880 / m 12:23071):
  - own-product stock list;
  - inline stock / min-stock edit;
  - low-stock filter (stock ≤ min);
  - manage-stock switch;
  - the threshold comes from notification settings.
- **Categories** (12:14144; inner 12:14465 / m 12:22248; add 12:17672 / m 12:22624):
  - list, toggle, sort, products in a category, add/edit form;
  - "request category change" when the category is outside `selling_category_ids` (tenant change request).
- Tests:
  - `InventoryUpdateTest` (validation, permission, cross-tenant);
  - `VendorCategoryPagesTest` (inner page, change-request path).

- Backend data (done, 2026-12-01): inventory view gets `$counts`, `$lowStockThreshold`, `$settingsUrl`, option lists, `$dataUrl` (view=inventory, `stock=low_stock` filter); `PATCH own-products/{id}/stock` accepts `stock`, `variants[id]`, `min_stock`, `manage_stock` and answers `{stock, min_stock, manage_stock, low_stock}`. Categories index gets `$categoryChange` {current, options, pending} + `$changeRequestUrl` (`POST catalog/categories/change-request` {category_ids[], reason?} → tenant change request).

## B7: Orders + Customers

- **Orders** (12:15191 / m 12:23476):
  - list: filters status (OrderStatus enum), payment status, date range, search;
  - "vendor owes platform" column; CSV export;
  - detail reskin: shipping status only for own-product orders, cancel with a reason, manual refund, pay-platform link.
- **Customers** (12:15544 / m 12:23838):
  - list (search, status, export), create modal (phone = intl-tel), detail (profile, addresses, payment history).
- Tests:
  - `VendorOrdersListTest` (filters, export columns, Money formatting);
  - `OwnOrderShippingStatusTest` (403 on central-product orders);
  - `VendorCustomersTest`.

- Backend data (done, 2026-12-01): orders data/export validated by `VendorOrderListRequest`; new `owed` column (vendor owes platform); CSV adds `owed_to_platform_usd` and uses settlement figures; index gets `$stats.owed` (Money), `$dataUrl`, `$exportUrl`; the shipping modal answers 403 on central-product orders. Customers data/export validated by `VendorCustomerListRequest`; index gets `$dataUrl`, `$exportUrl`, `$createUrl`.

## B8: Requests + Add request

- **Requests hub** (12:15910 / m 12:24211):
  - tabs product / manufacturing / brand (+ tenant changes);
  - status filters per enum; unread badge;
  - thread page with attachments (Reverb);
  - pay a payment request.
- **Order new product** modal (12:14977).
- **Add request** (12:16096 / m 12:24527): manufacturing form (name, description, quantity, linked product (Select2 ajax), reference URL, images), product-request form.
- Permissions: `requests.products.*`, `requests.manufacturing.*`, `requests.brands.*` on **every** route (the old system had none on manufacturing/brand).
- Tests:
  - `VendorRequestsHubTest`;
  - `ManufacturingRequestCreateTest` (validation, files);
  - a cross-tenant id test for each request type.

- Backend data (done, 2026-12-01): list rows add `reply` (latest platform reply = Figma "Admin Notes"; internal admin_notes never sent) and `meta` (mobile cards); "download report" on every kind (`requests.<kind>.export`); index gets `$dataUrl`, `$exportUrl`, `$createUrl`, `$tabs['tenant-changes']` {href Settings › General, count pending, data_url `requests.tenant-changes.data`}; manufacturing form accepts `url` (reference URL). Every `vendor.requests.*` route has a vendor permission (sweep test). Open: a dedicated tenant-changes page (`vendor.requests.tenant-changes.index`, nav entry exists) needs a Blade view first.

---

## B-REG: Registration parity (BA §1.3), about 1 h

- Files:
  - `Platform/Http/Requests/Central/CompleteRegistrationStoreRequest.php`;
  - `CompleteRegistrationAccountRequest.php`;
  - `Platform/DTOs/RegistrationStoreData.php` / `RegistrationAccountData.php`;
  - `VendorRegistrationService`, `RegistrationPaymentController` + `RegistrationPaymentService`;
  - the `central/register/*` and `central/signup/payment` views.
- Work:
  1. **Account type** individual / company on the account step (`ComplianceAccountType` enum). Carried into the compliance profile at provisioning.
  2. **Category cap** = the plan's `PlanLimit::Categories` (unlimited → no cap; 0 categories offered → skip the field). The preview hides empty categories.
  3. **Affiliate coupon** on the payment step:
     - `ApplyRegistrationCouponRequest` → `Affiliates` coupon service (validate code, plan price, e-mail);
     - the discounted USD minor amount is stored on the registration;
     - re-validated server side before the charge.
  4. Profit % range per the client's answer (default: keep 0–100).
  5. Check that the paid registration sends the tenant and admin "subscription activated" mails and the invoice exactly once.
  6. Check that the default vendor roles are seeded.
- Tests:
  - `RegistrationAccountTypeTest`;
  - `RegistrationCategoryLimitTest` (plan cap, unlimited);
  - `RegistrationCouponTest` (valid, expired, re-validation at charge, amount in minor units);
  - `PaidRegistrationNotificationsTest`.

## B-SETUP: Checklist that works right after registration (BA §2.2), about 1 h

- Files:
  - `Platform/Enums/SetupStep.php`, `Services/OnboardingService.php`;
  - new `Platform/Repositories/Contracts/SetupSignalsRepositoryContract.php` + implementation (one query per signal, no god helper);
  - `components/vendor/setup-progress.blade.php`;
  - `Http/Controllers/Vendor/{DashboardController,OnboardingController}`;
  - `Storefront/Http/Middleware/EnsureStoreAvailable.php`.
- Steps (decision #159), in this order:

| Step | Required | Done when |
|---|---|---|
| StoreDetails | required | name, phone, description, address |
| CountriesLanguages | required | selling countries set **and** ≥ 1 active store language |
| Categories | required | `selling_category_ids` not empty |
| ImportProducts | required | — |
| Theme | required | — |
| Logo | required | image **or** text wordmark |
| PaymentReadiness | skippable | an active store gateway whose last connection check passed; no longer hard-coded false |
| Compliance | required | the 12 + 1 field rule from `ComplianceCenterService` |
| Pages | required | a `pages_reviewed_at` store setting, stamped on the first save or on a "Mark reviewed" action on the Pages list |
| Domain | optional | — |
| Tour | optional | — |
| Launch | required | `LaunchedAt` |

- **First login**: `DashboardController::home` redirects to `vendor.onboarding.setup` while `LaunchedAt` is null. The tour opens once (`tour_seen`) as an overlay, not as a forced redirect loop.
- **Dismiss**: "Hide checklist" stores a per-staff `setup_dismissed_at`. The widget hides on its own at 100 %. The sidebar badge stays until launch.
- **Storefront gate**: an Active store that is not launched shows the existing `pages.errors.not-launched` to the public. Staff previews pass through (signed preview).
- **Soft gating** (no redirects): the Products / Orders pages show a banner linking to the missing step.
- **Checklist works immediately**:
  - the progress reads only central tenant columns + store settings, so it renders while provisioning;
  - a provisioning-pending store shows a "setting up your store" state instead of errors.
- Tests:
  - `SetupChecklistFreshVendorTest`: a newly registered store shows each step's expected state and links to existing routes;
  - `PaymentReadinessStepTest`;
  - `ComplianceStepTest`;
  - `LaunchGateTest` (not launched → 200 not-launched page; launched → home; preview passes);
  - `FirstLoginRedirectTest`.

---

## Order and parallelism
1. B1 + B-REG in parallel.
2. B2 + B-SETUP in parallel.
3. B3 … B8, two at a time:
   - B3 ∥ B4;
   - B5 ∥ B6;
   - B7 ∥ B8.

Every page batch depends on B1 + B2. Each batch is about 1 hour; split it if SPEC shows more states than listed.

## Open questions for the client
1. Profit % at registration: the old system allowed 0–1000 %, nogrgr allows 0–100 %. Which range?
2. Should a store that is registered but not launched be hidden from the public, as in the old system (we assume yes), or go live as soon as it is provisioned?
