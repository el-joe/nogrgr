import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { fileURLToPath, URL } from 'node:url';
import { readdirSync } from 'node:fs';
import motionBudget from './resources/js/storefront/core/motion/budget.vite.js';

/**
 * One CSS + one JS entry per surface. Every custom CSS/JS file must be reachable
 * from an entry (no CDN, no inline scripts/styles).
 */
const surfaces = ['admin', 'vendor', 'affiliate', 'owner', 'central', 'storefront-ecommet', 'storefront-elora', 'storefront-souqify'];

/** Demo imagery (generated locally, docs/plan/comfyui.md) for the storefront motion gallery. */
const demoImages = readdirSync('resources/images/demo')
    .filter((file) => file.endsWith('.avif'))
    .map((file) => `resources/images/demo/${file}`);

/** Central website imagery (Figma exports + docs/plan/comfyui.md generations). */
const centralImages = readdirSync('resources/images/central', { recursive: true })
    .map((file) => String(file).replaceAll('\\', '/'))
    .filter((file) => /\.(webp|avif|svg|png)$/.test(file))
    .map((file) => `resources/images/central/${file}`);

/** Vendor panel brand lock-up (client Tenant Panel side menu 12:15498), used by <img> in vendor::sidebar. */
const vendorBrand = readdirSync('resources/images/vendor/brand')
    .filter((file) => file.endsWith('.avif'))
    .map((file) => `resources/images/vendor/brand/${file}`);

/** Vendor analytics KPI illustrations (Lottie GIF stills from Figma 12:16244 / 12:16836), used by <img> in reporting::vendor.analytics._kpis. */
const vendorAnalyticsArt = readdirSync('resources/images/vendor/analytics')
    .filter((file) => file.endsWith('.gif'))
    .map((file) => `resources/images/vendor/analytics/${file}`);

/** Payment method card images (Figma Ecommet footer 1:610), used by <img> in the Ecommet footer "We accept". */
const paymentImages = readdirSync('resources/images/payments')
    .filter((file) => file.endsWith('.avif') || file.endsWith('.svg'))
    .map((file) => `resources/images/payments/${file}`);

/** Elora art used by <img> via Vite::asset: Velvet "FLASH SALE" artwork (Figma 1:29078, elora/velvet/flash) and the v1 flash-sale fallback banner (elora/v1/flash). */
const velvetArt = ['resources/images/elora/bg-velvet/flash-logo.avif', 'resources/images/elora/flash-sale.avif', 'resources/images/elora/flash-sale-mobile.avif'];

/** Storefront default avatar of the phone account block (x-sf::account-chip, shell spec section 4), used by <img> via Vite::asset. */
const storefrontArt = ['resources/images/storefront/avatar-default.svg'];

/** Per-variant storefront stylesheets (decision #191): a store page loads only its own variant's layer. */
const storefrontBundles = readdirSync('resources/css/storefront/bundles')
    .filter((file) => /^(elora|souqify)-\d+\.css$/.test(file))
    .map((file) => `resources/css/storefront/bundles/${file}`);

/** Store fonts a vendor can pick in Appearance (VEN-034b, StoreFont::cssEntry()), loaded only when chosen. */
const storeFonts = readdirSync('resources/css/storefront/fonts')
    .filter((file) => file.endsWith('.css'))
    .map((file) => `resources/css/storefront/fonts/${file}`);

export default defineConfig({
    plugins: [
        laravel({
            input: [...surfaces.flatMap((surface) => [`resources/css/${surface}.css`, `resources/js/${surface}.js`]), ...demoImages, ...centralImages, ...vendorBrand, ...vendorAnalyticsArt, ...paymentImages, ...velvetArt, ...storefrontArt, ...storeFonts, ...storefrontBundles, 'resources/js/storefront/custom-theme.js'],
            refresh: ['resources/views/**', 'app/Modules/**/resources/views/**', 'app/Modules/**/routes/**', 'lang/**'],
        }),
        tailwindcss(),
        motionBudget(),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
            '@css': fileURLToPath(new URL('./resources/css', import.meta.url)),
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
