# Central website — Figma audit and browser test (2026-12-03)

Figma file `2wXSYbP5gQSJHiVQWJJpSf`, page "Central Website" `12:41054` (+ the "Central Website additions" frames 125:* / 127:* / 133:* already mapped in `05-page-coverage.md`). Read-only in Figma. Tested in the built-in browser on `localhost:8000`: OS colour scheme dark AND light, panel `theme=dark` cookie present, en and ar (RTL), 390 / 820 / 1440. No Pest / Playwright (client rule).

## Client bug: near-white text on the sign-up plan step

Root cause and rule: decision #200. `x-layouts.document` put `.dark` on `<html>` from the panels' `theme` cookie on every non-storefront surface; panels share the host, so the light-only central site got the panel dark tokens. Fixed for every central page (only admin / vendor / affiliate / owner may be dark). Re-checked with cookie + OS dark: all text #41251e on white, `<html>` has no `dark` class on 18 central URLs x 2 locales x 3 widths.

## Page → Figma frame → result

| Page (route) | Figma frame | Result |
|---|---|---|
| Home `/` | 12:41421 · m 12:42786 | match (plans / reviews / blogs are live data) |
| Templates `/templates` | 12:41985 · m 12:43584 | match |
| Templates by category `/templates/category/{slug}` | 12:42161 · m 12:43373 | differs because: the Figma "Category" frame is a category picker with Confirm; that choice lives in the sign-up store step (additions 133:12577, Select2), the route shows the filtered template grid |
| Theme preview `/themes/{slug}` | additions 127:11426 · m 127:11559 | works; local demo store not provisioned, so the full-page screenshot fallback shows (by design) |
| Pricing `/pricing` | 12:42011 · m 12:43222 | **fixed**: toggle / cards at the Figma offsets (were 41 px too high); monthly / yearly toggle + ?term + Purchase link work; "Lifetime" tab not shown because no plan has a lifetime price (data) |
| How it works `/how-it-works` | 12:41810 · m 12:43441 | **fixed**: missing Figma play-cursor decoration (12:41822) added |
| About `/about` | 12:41879 · m 12:43671 | match (+ admin CMS sections below) |
| Contact `/contact` | 12:41842 · m 12:43632 | **fixed**: contact rows fall back to the support e-mail (Figma always shows them). Differs because: form has Phone (intl-tel-input) + Subject instead of Figma "Website" (contact inbox fields, decision on WEB-008). Validation (422 per field) and success state tested |
| FAQs `/faqs` | 12:41906 · m 12:43700 | match; grouped by admin FAQ category (content); accordion tested |
| Terms `/terms` | 12:41891 · m 12:43683 | match |
| Privacy `/privacy`, static `/pages/{slug}` | additions 127:11603 / 127:11792 | match |
| Blog `/blog`, post `/blog/{slug}` | additions 127:11911 / 127:12209 | match ("More+" slot shows the active page, as Figma variant "about") |
| Log in `/login` | 12:42268 · m 12:43512 | match; wrong credentials error tested. Social buttons hidden until Google / Apple are configured in the admin (decision #69) |
| Forgot / sent / reset / invalid token | additions 127:12477 / 12646 / 12754 / 12867 | match; sent state + resend timer tested |
| Sign up `/register` | 12:42223 · m 12:43467 (fields per additions) | **fixed**: shell now uses the site navbar (More+) and footer |
| Plan step `/register/plan` | additions 125:10149 · m 125:10421 | **fixed**: dark text (root cause above); a single plan card is centred like the Figma row |
| Payment `/register/payment` | additions 125:10606 · m 125:10779 | match; Stripe test-mode card payment completed → success page (125:12081) |
| Complete account / store `/register/complete` | additions 125:11277 / 125:11537 / 133:12577 | match; account + store (sub-domain availability, Select2 categories, profit %) submitted |
| Provisioning `/register/provisioning/{id}` | 12:42305 · m 12:43549 | match; store `qa-central-audit` (qacentralaudit.localhost) provisioned by the worker, "Your store is ready" |
| Footer (every page) | FOOTER 12:42562 · m 12:42611 | **fixed**: Figma sizes (20 / 24 px, 104 px gaps from 1280 px) and column order; register pages had a second footer copy whose links wrapped and whose Blog link was dropped (wrong route name) |
| Navbar / mobile menu | 12:42345 · 12:43747 / 12:43752 | **fixed**: mobile bar 48 px + Figma shadow, menu links 14 px / gap 16; register pages now show More+ |
| Newsletter | 12:42512 strip | works (success toast, ar); 429 toast shown when throttled |
| Language switch | 12:42481 | works, full RTL mirror on every page |
| 404 | additions 127:12974 | match |

Frames without a page: alternative landing "NO GRGR" 12:25861 (dropped, WEB-031); Figma "Category" picker 12:42161 as a stand-alone page (see above). Pages without a frame in 12:41054: theme gallery `/themes`, blog, privacy, static pages, auth recovery, payment / account / store steps, error pages — all designed in "Central Website additions".

## Checks on every page
- No horizontal scroll at 390 / 820 / 1440, en and ar (scrollWidth measured on 18 URLs per width / locale).
- `dir` / `lang` correct; no `.dark` class in either OS scheme.
- No dead links: 57 internal links from 16 pages all 2xx / 3xx.
- Console: no errors on the pages walked (only 429 lines from the deliberate throttle test).

## Not tested / limits
- 419 / 500 / 503 views: not triggerable without changing the server; covered by CentralPagesTest (not run, client rule).
- Social sign-in (Google / Apple): no provider configured locally.
- Theme live demo: demo store not provisioned locally (fallback screenshot shown).
- Contact "Website" field and plan "Lifetime" tab: product / data decisions, not changed.
- QA account created: `qa-central-audit1@example.test` (store `qa-central-audit`), may stay.
