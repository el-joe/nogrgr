# Seeding: live defaults and demo data (decision #217)

```
php artisan nogrgr:seed-live                      # production defaults only, idempotent, safe to re-run in production
php artisan nogrgr:seed-demo                      # demo catalogue + 2 demo stores (needs the image pack)
php artisan nogrgr:seed-demo --tenants=my-store   # fill one store (created when missing); --tenants=none = central catalogue only
php artisan nogrgr:seed-demo --fresh              # remove the rows a previous demo run created, then seed again
php artisan nogrgr:seed-demo --products=300       # smoke test with the first 300 products
php artisan nogrgr:seed-demo --platform           # also make the first store the platform demo store (theme previews, read-only)
php artisan nogrgr:seed-demo --force              # required when APP_ENV=production
```

## Image pack
`backend/database/seed-assets/demo-images.zip` (kept out of git) is built with `php artisan demo:images:generate --zip`
(decision #216). It holds `manifest.json` + AVIF only: `categories/<slug>.avif`, `brands/<slug>.avif`, `banners/<key>.avif`,
`products/<image-key>.avif`. The command extracts it to `storage/app/demo-seed-<token>/`, imports through the normal media
pipeline and always deletes the folder afterwards. Re-running never duplicates images or rows. Products whose image is not in
the pack are created without a gallery and get one on the next run once the pack has it.

## What LiveSeeder installs
Permissions and roles, countries, cities, currencies, languages (ar default, en), default branch, central website starter content
and the theme catalogue, plans (Starter 29, Growth 59, Scale 149 USD / month), product badges, e-mail templates (one per event),
business settings defaults, payment gateway registry. Create the first admin with `php artisan admin:create`.

## What DemoSeeder creates (full pack)
| Area | Count |
|---|---|
| Categories | 100 (24 parents) |
| Brands (logos + product manufacturer) | 60 |
| Products | 5,700 (archetype x brand x series), each with every colour x size as variants (92,225 variants, 14-21 per product), prices, stock, SEO, ar / en copy |
| Central banners / flash sales / coupons | 24 / 4 / 7 |
| Per store | selection of the catalogue (#65), 40 customers, 120 orders, ~110 reviews, favourites, banners, coupon, flash sale |

Demo store logins: owner `<slug>@<central domain>` / `password`; customers `demo.customer1@example.com` ... `40` / `password`.
