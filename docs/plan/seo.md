# SEO and PageSpeed rules (central website + storefronts)

Decision #191. Applies to every public page; check this list before adding a page, a theme
section or a stylesheet.

## Head tags

- **Storefront:** every page renders `<x-sf::seo>` from `App\Modules\Storefront\DTOs\SeoData`.
  Controllers build it with `StorefrontSeo` (`page`, `home`, `listing`, `product`); a page that
  passes none gets `StorefrontSeo::fallback($title)` from `x-sf::layout` — so every page has a
  `<title>`, meta description (≤ 160 chars, `seo.page_description` / `seo.home_description`
  static texts when the page has none), canonical, hreflang, Open Graph / Twitter.
- **Canonical host:** storefront canonical, `og:url`, hreflang, JSON-LD URLs, sitemap and the
  robots `Sitemap:` line use the store's **primary domain** (`StoreCanonicalUrl`, cached 10 min
  per store), never the host the visitor typed.
- **hreflang:** one `<link rel="alternate">` per language the store switched on
  (`Localization\Services\StoreLanguages`), target `?lang=<code>` (decision #179) + `x-default`
  = the clean URL. The sitemap repeats the same alternates (incl. `x-default`).
- **noindex** (`noindex, follow`): account, auth (login / register / password / verify),
  cart, checkout, payment, orders, returns, support tickets, favorites, notifications, search
  — `StorefrontSeo::PRIVATE_ROUTES` (route-name prefixes). Lighthouse marks these pages
  "blocked from indexing" (SEO < 100) on purpose.
- **Central website:** `content::central.partials.seo-head` from `Content\Support\SeoData`
  (`CentralSeo`), same rules; central sitemap / robots in `Content\Http\Controllers\SeoController`.

## Structured data (JSON-LD islands only, no other inline script)

| Page | Graphs |
|---|---|
| Store home | `Organization` (name, url, logo), `WebSite` + `SearchAction` (`/search?q=`) |
| Listing / category / offers | `BreadcrumbList`, `ItemList` of the cards on the page |
| Product | `Product` (name, images, description, sku, brand, `Offer` with price **in the shown currency**, availability, condition, `AggregateRating` only with reviews), `BreadcrumbList` |

Validate with the Rich Results test / Schema.org validator after changing a graph.

## Sitemap / robots (per store host)

- `GET /sitemap.xml`: home, listing hubs, categories, sellable products of the default country,
  published store pages; `lastmod` where known; ≤ 45 000 URLs.
- `GET /robots.txt`: disallows panels, JSON APIs, account, geo lookups and the private shopping
  pages; lists the sitemap on the primary domain.

## Performance rules

- **CSS:** a store page loads one stylesheet — `resources/css/storefront/bundles/{family}-{variant}.css`
  (Elora / Souqify) or `storefront-ecommet.css` — chosen by `StorefrontAssets`. Keep the import
  order of `*-base.css` → variant layer → `*-tail.css`; a new variant layer must be scoped to its
  `[data-theme-variant]` / its own class prefix. Tailwind scans only storefront sources
  (`bundles/tailwind.css` `@source` list): add a directory there when a new module renders
  storefront markup, or its utilities will be missing.
- **Swiper:** the core Swiper CSS is part of the page stylesheet, so rails / heroes are laid out
  before the lazy Swiper chunk runs (no layout shift at init). Slides keep their wrapper's role
  (`<li>` in lists, `role="none"` in tablists).
- **JS:** heavy widgets are dynamic imports behind a DOM check (Swiper modules, intl-tel-input,
  account / checkout bundle, product page, inbox, tracking). Never import them statically from
  an entry.
- **Images:** width + height on every `<img>`; only the LCP image (first hero slide or first
  above-the-fold card) is `loading="eager" fetchpriority="high"`; everything else `lazy`.
  Product cards carry `srcset` (`-thumb` 240 / `-card` 600, `ImageVariant::cardSrcset`) with
  `sizes="auto, …"`. `object-contain` everywhere.
- **Fonts:** self-hosted @fontsource, `font-display: swap`, unicode-range subsets; only the body
  regular weight of the page direction is preloaded (`FontPreload`).
- **Server (recommended, not relied on):** gzip / brotli for text assets and immutable caching
  for `/build/` — see `deploy.md`.

## Checklist for a new public page

1. Controller passes a `SeoData` (or the page is fine with the fallback) — title ≤ 60 chars,
   description present.
2. Private page? Its route name starts with a `PRIVATE_ROUTES` prefix.
3. JSON-LD where a rich result exists; prices from the shown currency.
4. One `<h1>`, headings in order, links with descriptive text (no bare "See all" without an
   accessible name that says what).
5. Images: width / height, lazy below the fold, `srcset` for catalogue photos.
6. Run Lighthouse mobile + desktop on the page (see the matrix in the decision) before commit.
