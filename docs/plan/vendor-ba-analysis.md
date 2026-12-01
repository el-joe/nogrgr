# Vendor (tenant) panel: business analysis of the old system

Date 2026-12-01. Scope: tenant registration, the vendor setup checklist, and the vendor-panel pages that the redesign to Figma **Tenant Panel 12:10147** covers.
Sources: `/var/www/multi-vendor` (old code, reference only), `old-system-docs/dashboard-tenant.md`, `docs/plan/vendor-figma-audit.md`.
Build plan: `docs/plan/vendor-panel-redesign.md`. Figma specs: `docs/plan/vendor-figma-specs.md` (being written by the designer).

The old project shows what to build and which rules apply. We do not port its code. Its Livewire classes, `TenantPanelRepository` (more than 3,000 lines) and `TenantNavigation` helper are god classes. In nogrgr this work becomes module services, repositories and enums.

Status legend:
- **exists**: built in nogrgr with the same data and logic. Only the redesign is left.
- **partial**: built, but a rule, field or state from the old system is missing (the gap is named).
- **missing**: not built.

---

## 1. Registration flow

### 1.1 Old flow, screen by screen

| # | Screen / step | Old file | Fields and validation | Behaviour |
|---|---|---|---|---|
| R1 | **Choose plan** (`/register`, step 1) | `app/Livewire/Website/RegisterPage.php` (`$step = 1`), view `resources/views/livewire/website/register.blade.php` | `packageId`: nullable, `exists:packages,id`; only packages with `status = published` are listed; `?packageId=` deep link (`#[Url]`) | Free plan (price 0) or a paid plan. The plan's `trial_days` sets `trial_ends_at` later. |
| R2 | **Your details** (step 2) | same | `email`: required, email, max 255. `phone`: nullable, max 50, regex `^\+?[0-9]+$`. `acceptCompliance`: required **only when** compliance documents are published (`ComplianceService::compliancePagesExist()`). Google / Apple buttons (`routes/central.php:200`, intent `register`/`register-popup`) | Social sign-in fills the e-mail and name and skips the verification e-mail for free plans. |
| R3 | **Payment** (step 3, paid plans only) | same + `app/Http/Controllers/Website/RegistrationPaymentController.php` | `gatewayCode`: required, `exists:payment_gateways,code` with `status = active` and `type = vendor_payments`. Inline card fields for stripe / authorize_net / 2checkout. **Affiliate coupon** (`applyCoupon`: upper-cased, `AffiliateService::validateCoupon($code, price, email)`, re-validated server side before charging) | The draft is stashed in the session as `website.register.pending` → `register/payment/{gateway}/{uuid}/charge` → gateway → `success` (verify) / `cancel`. On success a `PendingRegistration` is created with `payment_data` (amount, gateway, coupon, price after discount). |
| R4 | **"Check your e-mail"** state | `RegisterPage::createPendingAndSendEmail()` | Resend is limited to 3 per hour per e-mail (`RateLimiter`, key `website-register-resend:{email}`) | `PendingRegistration` row: token (64 chars), email, phone, locale, package, `affiliate_referral_id` (from the referral cookie), compliance version/acceptance, `expires_at = now + 48 h`. Mail: `TemplateMailService::sendRegistrationCompleteLink` (plan name, link, expiry). |
| R5 | **Complete registration, step 1: shop setup** (`/register/complete?token=`) | `app/Livewire/Website/CompleteRegistrationPage.php` | `name`: required, max 255. `password`: required, min 8. `passwordConfirmation`: same. `accountType`: `individual`/`company` (default individual). `shopName`: required, max 255, **live sub-domain check** (`Str::slug(shopName)` must not match `tenants.data->slug` or `domains.domain LIKE slug.%`). `domainType`: `subdomain`/`custom`. `customDomain`: required if custom, FQDN regex, unique in `domain_requests` and `domains`. `profitPercentage`: nullable, numeric, 0–**1000** (default 0) | Invalid, expired or used token → "invalid link" state. A used token restores the success state (DNS check). The required DNS records (`dns_records.is_required`) are shown before submit when the domain is custom. |
| R6 | **Complete registration, step 2: categories** | same | Shown only when the plan has `categories_count > 0`. `selectedCategoryIds`: required, min 1, **max = plan `categories_count`**, each one a live central category. The preview tree hides categories that have no products. | Plans with `categories_count = 0` skip this step (unlimited). |
| R7 | **Finalize** | `app/Services/WebsiteRegistrationService.php::finalize()` | — | Unique slug (`slug`, `slug-2`, …) and sub-domain `slug.{central}`. Tenant created with `status active`, `package_id`, `primary_language_id` (registration locale), `trial_ends_at`, `profit_percentage`, `category_ids`, `account_type`, compliance version. **Partner (affiliate) account** for the vendor (`TenantAffiliateService::forTenant`). **Referral marked converted.** Custom domain → `DomainRequest` (pending). `TenantOwner` row (central login, OAuth ids). Paid plan → central `PaymentLog`. Then `ProvisionTenantJob` (deferred) and `SyncProductFixedShippingCosts`. |
| R8 | **DNS check** (custom domain only) | `CompleteRegistrationPage::checkDns()` | — | The success screen shows the DNS records and a "Check DNS" button (`DnsRecordService::checkDomain`), then "Continue". |
| R9 | **Store setup wizard** (`/register/setup/{tenantId}`) | `app/Livewire/Website/StoreOnboardingWizard.php` | Step 1 **countries**: required, min 1, existing ids. Default = registration countries, otherwise every `is_active_for_tenants AND is_free` country; "select all". Step 2 **languages**: the tenant languages to activate (waits until provisioning is ready). Step 3 **done → launch** | Steps can be skipped. `launch()` sets `launch_ready = true` → redirect to `http://{domain}/admin/login`. If the store is already launch-ready, it redirects straight away. Theme = the admin panel's default template (no picker). |

### 1.2 Old provisioning (`app/Jobs/ProvisionTenantJob.php`, queued, 2 tries, timeout 900 s)
1. Create the tenant DB, or claim a pre-migrated one from `TenantDatabasePool` (then `RefillTenantDatabasePoolJob`).
2. Sync the **core sections** in one transaction: `languages`, `currencies`, `settings`, `payment-gateways`, `themes` (copied from central).
3. `TenantService::syncTenantOwnerAdmin`: upsert the default roles (`Store Owner`, `Manager`, `Support` from `AdminRole::defaultRoleDefinitions()`) and the owner admin (same password hash) with appearance defaults.
4. Paid plan → tenant `subscriptions` + wallet `transactions` (`createTenantBillingRecords`, end date from the package term).
5. Seed the default footer pages (`StaticPageService::seedDefaultFooterPages`).
6. Set `provision_status = ready`.
7. Dispatch `SendTenantRegistrationNotificationsJob`, which sends:
   - **tenant welcome mail** (store URL, admin login URL, sub-domain URL);
   - **admin bell notification** "New Tenant Registered";
   - for a paid plan: **affiliate commission approval**, **admin "subscription activated" mail**, **tenant "subscription activated" mail** and **wallet receipts** (tenant and admin).
8. Chain the catalog sync: the remaining sections, `ApplyTenantProfitPercentageJob` after `products`, then `MarkTenantSyncReadyJob` (`sync_status = ready`).

Currency: the central currencies are copied. USD is the base. Default languages: the copied central languages that are active; the wizard activates the vendor's choice.

### 1.3 Nogrgr status, registration

Nogrgr order (Figma Central Website, WEB-016): sign-up (e-mail + phone + compliance) → plan → payment → verify e-mail → complete (account, then store) → provisioning page → panel login → setup wizard inside the panel.

| Item | Status | Nogrgr path / gap |
|---|---|---|
| Plan choice (trial / paid, billing term) | exists | `Platform/Services/RegistrationFlowService.php::choosePlan`, `Http/Requests/Central/ChoosePlanRequest.php`, `Enums/PlanChoice.php` (Trial/Paid), `Billing/Enums/BillingTerm.php` |
| E-mail + phone + compliance accept + Google/Apple | exists | `SignUpRequest.php` (intl-tel `Phone` rule, `compliance: accepted`), `SignUpController::social` |
| Gateway payment (charge / success / cancel) | exists | `RegistrationPaymentController.php`, `RegistrationPaymentService.php` (USD only, decision on USD payments) |
| **Affiliate coupon on the paid plan** | **missing** | The controller header says "coupon hidden until P5". The old rule is `AffiliateService::validateCoupon` plus server-side re-validation before the charge. |
| Verify e-mail + resend limit + change e-mail | exists | `RegistrationVerifyController.php`, `RegistrationFlowService::resend/resendsLeft/changeEmail` |
| Link lifetime 48 h, invalid / used / expired states | exists | `VendorRegistrationService::linkLifetimeHours`, `central/register/link-state.blade.php` |
| Account step: name, password (min 8, confirmed), terms | exists | `CompleteRegistrationAccountRequest.php` |
| **Account type individual / company** | **partial** | Asked only in the Compliance Center (`Enums/ComplianceAccountType.php`). The old registration asked for it and it drives the compliance % (company registration number). |
| Store step: name, slug (live availability + suggestions), sub-domain/custom, DNS preview | exists | `CompleteRegistrationStoreRequest.php`, `RegistrationAvailabilityController`, `VendorRegistrationService::slugAvailable/slugSuggestions/dnsPreview` |
| Profit % | **partial** | 0–100, decimal 2, stored as bps. **Old range was 0–1000 %** (see the client question in the plan). |
| **Category selection limited by the plan** | **partial** | `category_ids` max 50 with top-level actives only. Needs `max = PlanLimit::Categories` (`Billing/Enums/PlanLimit.php`; unlimited = no cap) and the "hide empty categories" preview. |
| Provisioning (DB, core languages, static texts, owner, plan) | exists | `TenantProvisioningService::provision/run/retry`, job `ProvisionTenant`, statuses Pending → Provisioning → Active/Failed. Catalog sync is not needed (decision #65: products are read from central). |
| Roles seeding for the new store (Store Owner / Manager / Support) | exists, verify | `ensureOwner` in `TenantProvisioningService`. B-REG checks that the default vendor roles are seeded. |
| Default footer pages | exists | `Storefront/Listeners/EnsureStorePages.php` on `TenantProvisioned` |
| Welcome mail + admin notification | exists | `Platform/Listeners/WelcomeProvisionedVendor.php` (`VendorWelcomeNotification`, `VendorProvisionedNotification`) |
| Partner account + referral conversion | exists | `Affiliates/Listeners/CreateVendorAffiliate.php`, `RecordReferralOnRegistration.php` |
| Subscription-activated mails + receipts on a paid registration | partial, verify | Plan assignment is in `ensurePlan`. B-REG must check that the tenant mail, the admin mail and the invoice are sent once. |
| Provisioning page with polling | exists | `RegistrationProvisioningController` (signed status) → `central.tenant.login?store=slug` |
| Setup wizard (countries → languages → theme → launch) | exists | `SetupWizardService.php`, route `vendor.onboarding.setup` (VEN-007). The old wizard ran before login. Ours runs inside the panel after login. |
| **First login lands on the wizard / tour** | **missing** | `DashboardController::home` always redirects to the dashboard. Old: `EnsureTenantTourSeen` forced the tour (unless compliance acceptance was pending). The old wizard ran before login. |
| **Storefront hidden until launch** | **partial** | `Storefront/Http/Middleware/EnsureStoreAvailable.php` blocks only Pending/Provisioning/Failed. Old `StoreLaunchGate` also blocked an Active store until `launch_ready`, or until all setup steps were done. |

---

## 2. Setup checklist / onboarding

### 2.1 Old: three parallel mechanisms

**A. "Account Setup Progress" widget**
- Defined in `app/Helpers/TenantNavigation.php::setupProgress()`: 9 equal steps, `percent = done / 9`.
- Shown in the sidebar (`resources/views/tenant/layouts/partials/setup-progress.blade.php`). It is collapsible, and the expanded state is kept in `localStorage['tenant-setup-expanded']` (`resources/js/tenant/shell/setup-progress.js`).
- Also shown as the dashboard "Store power %" ring (`pages/dashboard/_hero.blade.php`).
- JSON endpoint `tenant.widgets.setup-progress`. `POST …/pages-reviewed` stamps `default_pages_reviewed_at`.

| Key | Label | Complete when | Link |
|---|---|---|---|
| email_verified | Email verified | the logged-in tenant admin `hasVerifiedEmail()` | dashboard (resend verification) |
| store_name_logo | Store name and logo set | tenant `phone` and `shop_name` are filled (`profileComplete`) | settings.account |
| category_selected | At least one category selected | the tenant category catalog has any row | categories.index |
| product_synced | At least one product synced | the tenant product catalog has any row | products.index |
| theme_selected | Theme selected | a `themes.is_active` row exists | store.themes |
| payment_gateway | Payment gateway configured | an active `payment_gateways` row with `connection_status` set | settings.payment-gateways |
| compliance_info | Compliance info completed | `complianceCompletionPercent() = 100`: 12 fields (business name, store name, country, phone, email, owner name, owner ID number, bank name, holder, account number, IBAN, national-ID document), plus the registration number for companies; city is optional | settings.compliance |
| default_pages_reviewed | Default pages reviewed/edited | setting `default_pages_reviewed_at` is filled | store.pages |
| storefront_launched | Storefront launched | `tenant.launch_ready`, or all 8 steps above are done | dashboard |

**B. Onboarding page** (`tenant.onboarding`, tabs `tour` | `setup`)
- Files: `app/Http/Controllers/Tenant/Panel/Onboarding/OnboardingController.php`, `app/Services/Tenant/OnboardingService.php`.
- **Tour**: 9 slides. Welcome, Dashboard, Catalog & Inventory, Orders & Customers, Analytics, Finance, Storefront, Settings, "You're all set".
  - complete or skip → `tour_seen_at` → redirect to the setup tab;
  - opening the setup tab also marks the tour as seen.
- **Setup items**, each with a done flag, a detail line and an action URL:
  - logo (text wordmark or image, AR/EN): **inline logo builder** (`saveLogo`);
  - theme (active theme name);
  - payment gateway, plus the **payment-readiness sub-list**: gateway connected, international, Apple Pay, Google Pay. It can be **skipped** (`payment_readiness_skipped_at`);
  - languages (any active);
  - profile (`phone`, `shop_name`);
  - store details (`shop_name`, `description`, `address`; link `settings.account#store-details`);
  - compliance (100 %).
- `?item=` highlights one item.
- **Dismiss** (`setup_dismissed_at`) also sets `launch_ready = true` for good.

**C. Gating middleware**
- `EnsureTenantTourSeen`: on any GET, redirects to the tour while `tour_seen_at` is null. Exempt routes are skipped, and so is the case where compliance acceptance is pending.
- `SetupGuard` (`tenant.setup:{step}`):
  - `theme` gates Products (skippable via `?skip_setup=1`, remembered in the session);
  - `payment_gateway` gates Orders (skippable);
  - `storefront` is mandatory until all core steps are done;
  - JSON requests get 409 + redirect.
- `StoreLaunchGate`: the public store shows "not launched" until `launch_ready` or all 8 steps are done.

### 2.2 Nogrgr status, checklist

Nogrgr has one checklist:
- enum `Platform/Enums/SetupStep.php`: StoreDetails, CountriesLanguages, Theme, ImportProducts, Logo, PaymentReadiness, Domain, Tour;
- states from `Enums/SetupStepState.php`;
- logic in `Services/OnboardingService.php::progress()`;
- rendered by `components/vendor/setup-progress.blade.php` on the dashboard and on the onboarding page; the sidebar "setup" badge counts open steps.

| Old item | Nogrgr | Status / gap |
|---|---|---|
| Email verified | verified before the account exists (registration verify step) | exists by design, so no checklist row |
| Store name + phone / store details (description, address) | `StoreDetails` = name + owner e-mail + owner phone | **partial**: description and address are not checked |
| Categories selected | — | **missing**: add `Categories` (the tenant `selling_category_ids` is not empty) |
| Product synced | `ImportProducts` = the store has any product selected/own | exists |
| Theme selected | `Theme` = `SetupWizardService::themeFamily()` not null | exists |
| Logo | `Logo` = `StoreSettingsService::logoPath()` not null, with inline upload | **partial**: a text wordmark also counts in the old system; nogrgr needs an image |
| Payment gateway configured | `PaymentReadiness` is **hard-coded `false`**, and only "skip" closes it | **partial (bug)**: done must mean an active store gateway with a successful connection check (`Commerce` gateways) |
| Payment-readiness sub-list | onboarding page | partial: check the four sub-items against `Commerce/…/gateways` |
| Languages | folded into `CountriesLanguages` (done = selling countries set) | partial: the languages part is not checked; any active store language counts |
| Compliance 100 % | — | **missing**: add `Compliance` from `ComplianceCenterService` (same 12 + 1 field rule) |
| Default pages reviewed | — | **missing**: add `Pages` (setting stamp when the vendor opens or saves Pages; the old system had a "mark reviewed" button) |
| Storefront launched | wizard `launch` stamps `StoreSettingKey::LaunchedAt` | **partial**: not a checklist row, and launch does not gate the storefront |
| Custom domain | `Domain` (optional) | nogrgr extra (optional row, kept) |
| Tour | `Tour` | exists (complete / dismiss) |
| Dismiss the whole checklist | — | **missing**: "hide checklist" (per staff `setup_dismissed_at`); hidden automatically at 100 % |
| Forced first-run tour / wizard | — | **missing** (see §1.3) |
| Gating Products/Orders behind theme/gateway | — | **not ported on purpose**: soft gate only (banner + checklist link, no redirect); see decision #158 |

---

## 3. Old vendor panel

### 3.1 Menu tree (`TenantNavigation`)
Old groups → items (permission):
- **Overview**:
  - Dashboard (dashboard.view);
  - Products, also active for own-products, categories and badges (catalog.products.manage);
  - **Orders** › All Orders, Returns, Refunds, Return Analytics;
  - Customers;
  - **Your Store** › Themes, Page Builder, Pages, Appearance, Banners, Blade Theme;
  - **Ads & Marketing** › Coupons, Flash Sales;
  - Analytics;
  - **Request product** › Product, Manufacturing and Brand requests (unread badge);
  - Partner Program;
  - **Settings** › 14 items.
- **More**:
  - **Finance** › Subscriptions & Balance, Billing, Vendor Purchases, Settlement Payments, Payouts Received;
  - Get Started (hidden when setup is done);
  - Notifications, Support, Documentation;
  - Website URL.
- Hidden in code: Today's chances, Mobile App, App Themes, Languages (legacy), Subscribers, Buy Languages.

Nogrgr: `config/navigation/vendor.php` already has the same tree, grouped and with children; it is rendered by `App\Shared\Navigation\PanelShell` and `components/vendor/sidebar.blade.php`.
- Status **exists**. The redesign (B1) regroups it to the Figma side menu 12:15498 / 12:25829 with collapsible dropdown groups.
- Today's chances is a visible top item in nogrgr (`vendor.catalog.opportunities`), because the Figma has the page.

### 3.2 Pages

| Page (Figma) | Old logic | Nogrgr | Status |
|---|---|---|---|
| **Dashboard** (12:11267 / m 12:18171) | `Insights/DashboardController` + `TenantPanelRepository::dashboardOverview()`. See §3.3. | `Platform/Http/Controllers/Vendor/DashboardController.php`, `Services/Dashboard/VendorDashboardWidgetService.php`, `vendor/dashboard.blade.php` + `_pay-alert`, `_opportunities`, `_new-in`, `_storefront`, `_performance`, partner `affiliates::vendor._partner` | exists, redesign |
| **Notifications** (12:17282 / m 12:24611) | `Support/NotificationsController`: page, `feed` (paged JSON), `latest` (bell), `open/{id}` (resolves `NotificationLinks`, marks read), `markRead`, `markAllRead`; live on Reverb `tenant.{id}.notifications` | `Notifications/resources/views/vendor/index.blade.php`, `_row`, preferences | exists, redesign |
| **Order analytics** (12:16223 / m 12:24731) | `OrderAnalyticsController` (`viewData`, `dataMonthly`, `dataStatus`). Cards: Gross Sales, Collected, Outstanding, Average Order. Charts: gross vs collected (area), orders vs paid orders, new vs repeat customers, status donut. Tables: monthly rows, status rows. Cached 60 s per tenant | `Reporting/resources/views/vendor/analytics.blade.php` (`VendorAnalyticsTab::Orders`), `Services/VendorAnalyticsService.php` | exists, redesign |
| **CLV** (12:16815 / m 12:25310) | `CustomerLifetimeValueController`. Cards: Customers, Buyers, Repeat Buyers, Average Lifetime. Charts: top customer spend (bar), buyer mix donut (active / inactive / one-time / repeat), customer momentum (new vs repeat line). "What to watch" box: top customer, top spend, repeat buyers. Ranking table (top 10). Row = name, e-mail, orders, paid orders, total, paid total, average, last order (customers with ≥ 1 order, sorted by total) | `Reporting/Services/VendorAnalytics/ClvAnalytics.php` (`VendorAnalyticsTab::Clv`) | exists, redesign |
| **Today's chances** (12:12050 / m 12:18958; modals 12:14756, 12:14923) | `Catalog/TodayChancesController`. Active products with `cost_price < default_price`, ordered by margin `(price − cost) / price` desc, 12 per page. Context per card: sales velocity (orders in the last 0–30 days vs 30–60 days), category saturation (active peers in the primary category), market countries (`allowed_country_ids`). Dashboard fallback: random active products, then sample cards. Actions: select markets, create flash sale | `Catalog/resources/views/vendor/opportunities/*`, route `vendor.catalog.opportunities.*` | exists, redesign; modals VEN-015a/b still marked todo in the audit |
| **Products, central + markup** (12:12968 / m 12:21178; shipping modal 12:16200; AI social modal 12:15119) | `ProductsListController`. Filters: search, status, stock, category, **image search** (`image_ids`), sort. Actions: toggle active, toggle featured. "New products" = central products not yet selected → preview → add. Edit: price, per-variant real/sell price, profit margin, active, categories, badges, stock/weight override. Modals: price list per country (profit type/value) → `ApplyTenantProfitPercentageJob`, AI price, social posts, share. Pricing = central cost + vendor profit + fixed shipping (`docs/ORDER_FORMULAS.md` §1). Plan limit `products_limit` | `Catalog/resources/views/vendor/products/{index,new,edit,_modals,_price-list,_shipping}`; pricing in `Commerce\Pricing` | exists, redesign |
| **Own products** (12:13462; form 12:17411 / m 12:22819) | `OwnProductsListController` (list, delete); `OwnProductController` + `SaveOwnProductRequest`. Fields: sku, slug, base/sale/cost price, stock, min stock, manage stock, taxable, weight, active, featured, categories, badges, **countries** (`NULL` = all, `[]` = none, ids), primary image, variants. Rules: free shipping, visible only in the listed countries, fulfilled by the vendor | `Catalog/resources/views/vendor/own/{index,form,section,_card,_variant-row}` | exists, redesign |
| **Inventory** (12:17880 / m 12:23071) | Own-product stock: stock, min stock (low-stock alert), manage stock. There is no separate old page; the Figma adds it | `Catalog/resources/views/vendor/own/inventory.blade.php`, `_inventory-card`, nav `catalog.own-inventory`, stock threshold in notification settings | exists, redesign |
| **Categories** (12:14144; inner 12:14465 / m 12:22248; add 12:17672 / m 12:22624) | `CategoryController`: tenant rows linked to the central category, order, active, featured, thumbnail, parent. Toggle, delete, sort, products in a category. Allowed set = the tenant's `category_ids`; changes need a **category change request** (admin approval) | `Catalog/resources/views/vendor/categories/*`, change requests `vendor.requests.tenant-changes` | exists, redesign |
| **Orders** (12:15191 / m 12:23476) | `OrdersController`. Filters: search, status. Columns: order, customer, value, **vendor owes platform**, status badge; CSV export. Detail: items, totals (`OrderPricing`), settlement (`OrderProfitCalculator`, payout ledger). Actions: shipping status (**own-product orders only**), cancel (reasons), manual refund; pay platform for vendor-collected orders. Statuses: order `pending, processing, completed, shipped, delivered, cancelled, rejected, refunded`; payment `pending, pending_payment, paid, unpaid, failed, refunded, partially_refunded`; shipping `pending, in_delivery, shipped, delivered, cancelled` | `Commerce/resources/views/vendor/orders/{index,show,invoice}`, settle `vendor/settle` | exists, redesign |
| **Customers** (12:15544 / m 12:23838) | `CustomersController` (search, status; export, delete), `CustomerCreateController` (full name, e-mail, phone, address, country, city, password, active), `CustomerDetailController` (profile, toggle active, payment history, addresses CRUD, cities by country) | `Identity/resources/views/vendor/customers/{index,show,_form,_modal,_address-form}` | exists, redesign |
| **Requests** (12:15910 / m 12:24211; order-new-product modal 12:14977) | Product requests (title, description, URL, files; reply thread; statuses `pending, reviewing, in_production, completed, rejected, archived`; unread flag `tenant_has_unread`). Manufacturing (statuses `pending, under_review, in_production, completed, cancelled, rejected`; chat; cancel; pay a payment request). Brand (statuses `pending, under_review, approved, completed, cancelled, rejected`; chat; pay; delete). Filter by status | `Catalog/resources/views/vendor/requests/{index,show,_details,_payments}` | exists, redesign |
| **Add request** (12:16096 / m 12:24527) | Manufacturing: product name, description, quantity, linked product, reference URL, images. Product request: title, description, URL, files | `requests/create.blade.php`, `create-manufacturing.blade.php`, `_form` | exists, redesign |

### 3.3 Dashboard data (old formulas → nogrgr)
Source: `TenantPanelRepository::dashboardStats()` / `dashboardOverview()`. Period selector: 1 / 3 / 6 / 12 months. Nogrgr uses `Reporting/Enums/DashboardPeriod` (7d / 30d / 90d / 12m).

Per-order figures come from `orderFinancials` (nogrgr: `Commerce\Pricing`).

| Figure | Formula |
|---|---|
| Gross sales | Σ order net_total, all orders |
| Collected | Σ net_total of paid orders |
| Outstanding | Σ net_total of unpaid orders that are not financially void |
| Average order | gross / order count |
| Profit from platform products | Σ vendor_profit of paid central-type orders |
| Profit from own products | Σ vendor_profit of paid own-type orders |
| Total net profit | the two profits added |
| Tenant balance | subscription wallet balance |
| Orders, customers, active subscriptions, shipping revenue | counts / sums over the period |

- **Radar**:
  - paid rate = paid / orders;
  - repeat buyers = customers with > 1 order / customers;
  - catalog health = active / all products;
  - subscription health;
  - shipping mix = shipping / gross;
  - balance cover = balance / revenue, clamped to 0–100;
  - target line at 75.
- **Charts**: gross vs collected (area), shipping revenue (bar), new vs repeat customers (line), status donut.
- **Tables**: latest 8 orders (uuid, customer or Guest, total, gateway, date), top 6 customers (CLV rows), top 6 products (units, revenue, gross profit, margin).
- **Widgets**:
  - pay alert (amount owed to the platform → settlement);
  - partner banner (invite link, visits, traders, reward, commission type/value);
  - opportunities (6);
  - new-in central products (6, with "Add to my store" and pending count);
  - AI social posts (6);
  - store preview by country;
  - product request, brand, performance;
  - setup "store power" ring.

Nogrgr status: **exists** (`VendorDashboardWidgetService`, the per-widget error partial `_widget-error`). The money figures must come from `Commerce\Pricing` / the reporting fact tables, never be recomputed in the view. **Invariant: platform_profit + vendor_profit = order_grand_total.**

### 3.4 Known old defects not to repeat
- 53 business routes without a permission (manufacturing, brand, support, settlement, compliance). In nogrgr every route has `permission:*,vendor`.
- Central rows with `tenant_id` loaded without a tenant filter. Nogrgr uses the tenant scope plus cross-tenant id tests.
- Dead Livewire classes. Nogrgr has no Livewire.
- jQuery-heavy panel JS. Nogrgr uses vanilla JS / Alpine, with jQuery only where Select2/DataTables need it.
