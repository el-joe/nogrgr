# Settings coverage — old system → new project

Client item 6 / 7 ("search if there are missed configurations that should be taken to the new project"). Old = `/var/www/multi-vendor` (admin `app/Livewire/Admin/Setting/*`, `routes/central.php` settings group; vendor `routes/tenant_panel.php` store + settings groups). Checked 2026-12-03 against the code, not only the plan. Every new setting is stored in the database (decision #69).

## Admin

| Old setting (page · key) | New location | Status |
|---|---|---|
| General · `app_name` | Admin › Settings › General · platform name (en/ar) | carried over |
| General · `marketplace_name` | — | not carried over: duplicate of the platform name |
| General · `header_logo` / `footer_logo` | Admin › Settings › General · light / dark logo | carried over as a light/dark pair (panels and site have both themes) |
| General · `favicon` | Admin › Settings › General · favicon | carried over |
| General · `support_email` | Admin › Settings › General · support e-mail (+ phone) | carried over |
| General · social URLs (facebook, instagram, twitter, linkedin, youtube) | Admin › Settings › General · social links | carried over |
| General · `default_language` | Admin › Settings › General · default language | carried over |
| General · `default_currency` | Admin › Localization › Currencies · "Default display currency" | **added (decision #182)**: display fallback only, charging stays USD |
| General · `out_of_stock_archive_days` | Admin › Settings › General · archive days | carried over |
| Email configuration · mailer, host, port, username, password, encryption, from name / address | Admin › Integrations › Mail | carried over |
| Email configuration · `mail_queue` | Admin › Integrations › Mail · "Send through the queue" | **added (decision #182)** |
| Email templates (+ layout) | Admin › Settings › Email templates / Email layout | carried over |
| Social login · Google / Apple enabled, client id, secret | Admin › Integrations › Google / Apple | carried over (+ team id / key id / .p8 for Apple, app client ids) |
| Payment gateways (+ edit) | Admin › Integrations › Payment gateways | carried over |
| Payment gateway limits | Admin › Integrations › Payment gateways › Limits | carried over |
| Currencies (list, add / edit, active, default, rates) | Admin › Localization › Currencies | carried over; default flag added (#182) |
| Countries | Admin › Localization › Countries | carried over |
| — (new) Store setup quick-pick countries + order (were hard-coded) | Admin › Localization › Countries › Edit · "Show as quick pick in store setup" | **added (decision #203)** |
| Languages (list, add / edit) | Admin › Localization › Languages | carried over |
| Language `is_free` + auto-translate on create | Admin › Localization › Languages · "Free for stores" + "Generate with AI" | client item 15 (own decision) |
| Language purchases | Admin › Localization › Languages › Purchases | carried over |
| Translations | Admin › Localization › Translations | carried over |
| Translation key access | Admin › Localization › Translation key locks | carried over |
| AI settings · API key, base URL | Admin › Integrations › AI (OpenAI / FreeLLMAPI, per-capability provider) | carried over |
| AI settings · per-task models (text, vision, search, embedding, translation, image) | Admin › Integrations › AI · OpenAI: one model per task — text, translation, vision, web search, image, text-to-speech, embedding (`openai_*_model`); FreeLLMAPI: one model; plus one provider select per AI action and a connection test per provider that checks every model slot | carried over and extended (decision #187): TTS model added, provider switch per action, unavailable actions disabled with the reason |
| — (new client decision) Python AI worker | Admin › Integrations › AI · Python AI worker: URL, shared secret ("Generate new secret", stored encrypted, shown once to copy into worker.env), short / long timeouts, "Check connection" with the capability list (secret mismatch reported); provider options "Python scraper" (Price data — search source) and "Local embeddings (CLIP)" (Search by image); price data split into search source + match & validate; OpenAI voice model `openai_tts_model` (default gpt-4o-mini-tts, shutdown 2027-01-06 noted) | **added (decision #215, amended j)**; worker infra (host, port, model folder) in `python/worker.env` — no AI provider keys there |
| AI logo limit | Admin › Plans · plan limit "AI logos" (+ per-store limit overrides) | carried over as a plan limit |
| Maintenance mode (message, active, start, end) | Admin › System › Maintenance windows (platform and per store) | carried over |
| Return policy (window, fee, non-returnable, conditions, video-required reasons) | Admin › Returns › Policy (defaults + reasons list) | carried over |
| Default banners (per country) | Admin › Storefront › Banners | carried over (central + store banners merge, decision #65) |
| Home variants / Templates / Template parts / Blade theme queue | Admin › Storefront › Themes catalogue, Theme review queue | carried over (decision #120); template parts removed by the client (decision #202) |
| Badge product lists **per country** (old admin "badge products") | Admin › Catalog › Product badges · Country selector | **added (decision #182)**: the hub wrote only the "All countries" list |
| Affiliate default commission type | Admin › Settings › Platform › Affiliates | carried over (decision #177) |
| — (new client decision) Custom AI translation price per language run | Admin › Settings › Platform › Billing (`custom_translation_price_minor`, USD, 0 = free) | **added (decision #199)** |
| — (was `.env` / config in old) | Admin › Settings › Platform › Billing, Commerce, Domains; Integrations › Broadcasting, Cloudflare, Neozena, Geocoding, Firebase | new, no old counterpart |

## Vendor

| Old setting (route) | New location | Status |
|---|---|---|
| Store › Themes (+ per-country, variants) | Vendor › Store › Themes | carried over |
| Store › Home variants | Vendor › Store › Home variants | carried over |
| Store › Appearance (general, colours, social, promo banner, top links, footer) | Vendor › Store › Appearance | carried over |
| Store › Banners | Vendor › Store › Banners | carried over |
| Store › Pages | Vendor › Store › Pages | carried over |
| Store › Page builder | Vendor › Store › Page builder | carried over |
| Store › Blade theme upload (+ starter kit) | Vendor › Store › Custom themes | carried over |
| Store › Mobile app, mobile themes | Vendor › Store › Mobile app | carried over |
| Store › Coupons, Flash sales | Vendor › Promotions | carried over (moved out of Store) |
| Settings › General (+ country / category requests) | Vendor › Settings › General; requests in Requests center | carried over |
| Settings › Account | Vendor › Settings › Account | carried over |
| Settings › Compliance | Vendor › Settings › Compliance | carried over |
| Settings › Domains | Vendor › Settings › Domains | carried over |
| Settings › Currencies (active, default) | Vendor › Settings › Currencies | carried over (USD-only charging, decision #87) |
| Settings › Languages / Languages manage (enable free, buy paid, default) | Vendor › Settings › Languages | carried over; free languages return with client item 15 |
| Settings › AI translation | Vendor › Settings › AI translation, Translations | carried over |
| Settings › Staff (admins) | Vendor › Settings › Staff | carried over |
| Settings › Roles & permissions | Vendor › Settings › Roles | carried over |
| Settings › Payment gateways (edit, primary, check connection) | Vendor › Settings › Payment gateways | carried over; #212: mandatory with the store's own keys (old onboarding "Set Up a Payment Gateway"), webhook URL, mode warning, back to setup |
| Settings › Payment readiness | Vendor › Settings › Payment readiness | client item 7: was only the setup banner; page added |
| Settings › Email templates | Vendor › Settings › Email templates | carried over |
| Settings › Mail (own SMTP, test) | Vendor › Settings › Mail | carried over |
| Settings › Tracking (pixels) | Vendor › Settings › Tracking | carried over |
| Settings › Subscribers (+ export) | Vendor › Sales › Subscribers | carried over (moved to Sales) |
| Settings › Return policy | Vendor › Settings › Return policy | carried over |
| Help (articles) | Vendor › Help | carried over |
| — | Vendor › Settings › Notifications, Audit log | new, no old counterpart |

## Not carried over, on purpose

- `marketplace_name`: the platform name already serves it.
- Header / footer logo pair: replaced by the light / dark logo pair.
- A store-level "send mail through queue" switch: the old one was fixed to "off" for store SMTP; in the new project store mail follows the platform switch.
