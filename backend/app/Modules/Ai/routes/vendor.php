<?php

use App\Modules\Ai\Http\Controllers\Vendor\AdStudioController;
use App\Modules\Ai\Http\Controllers\Vendor\AiLogoController;
use App\Modules\Ai\Http\Controllers\Vendor\AiTranslationController;
use App\Modules\Ai\Http\Controllers\Vendor\ProductActionsController;
use App\Modules\Ai\Http\Controllers\Vendor\ProductAiToolsController;
use App\Modules\Ai\Http\Controllers\Vendor\ProductAiTranslationController;
use Illuminate\Support\Facades\Route;

/*
| Surface: vendor panel — AI tools of the store. VEN-012b "Translate with AI" of one
| product (custom provider, decision #44 a): names
| "vendor.catalog.products.ai-translate.preview|apply" (imported products,
| catalog.products.manage) and "vendor.catalog.own-products.ai-translate.preview|apply"
| (own products, catalog.own-products.manage). Provider calls are throttled.
| VEN-074 / 074a "AI translation" settings page: vendor.settings.ai-translation*
| (settings.languages.view: page, status, history | settings.languages.manage: buy a
| language, payment result / cancel, translate one part [.parts], run again, retry).
| VEN-010b "Fetch AI price data" + VEN-010c AI social posts of one product (provider per
| action, decision #187; plan `ai_calls`): vendor.catalog.products.ai-price[.show]|ai-social*
| (catalog.products.manage) and vendor.catalog.own-products.ai-price[.show]|ai-social*
| (catalog.own-products.manage).
| Product actions of the card ⋯ menu / product header (decision #218), remote modal bodies:
| vendor.catalog.{products|own-products}.actions.social|price|translate (….manage) and
| .actions.share (VEN-010d, ….view); History .ai-history[.destroy]; multi-country fetch
| .ai-price.batch; "Apply to price list" .ai-price.plan|apply (imported products).
| VEN-034a AI logo generator: vendor.store.appearance.ai-logo.generate|apply
| (store.appearance.manage, plan `ai_logos`).
| VEN-010c AI Advertising Studio + "Create your Ad" modal (decision #219, plan `ai_ads`):
| vendor.marketing.ads.index|data|show|download|studio|studio.history|music|versions|export
| (marketing.ads.view) and vendor.marketing.ads.products|studio.script|studio.images|
| studio.upload|studio.sample|cancel|export-size|store|retry|destroy (marketing.ads.manage).
*/

Route::middleware('auth:vendor')->prefix('marketing/ads')->name('marketing.ads.')->controller(AdStudioController::class)->group(function (): void {
    Route::middleware('permission:marketing.ads.view,vendor')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('data', 'data')->name('data');
        Route::get('{ad}', 'show')->whereNumber('ad')->name('show');
        Route::get('{ad}/download', 'download')->whereNumber('ad')->name('download');
        Route::get('studio', 'studio')->name('studio');
        Route::get('studio/history', 'history')->name('studio.history');
        Route::get('studio/music/{track}', 'music')->where('track', '[a-z0-9\-]+')->name('music');
        Route::get('{ad}/versions', 'versions')->whereNumber('ad')->name('versions');
        Route::get('{ad}/export/{kind}', 'export')->whereNumber('ad')->whereIn('kind', ['srt', 'cover'])->name('export');
    });
    Route::middleware('permission:marketing.ads.manage,vendor')->group(function (): void {
        Route::get('products', 'products')->name('products');
        Route::post('studio/script', 'script')->middleware('throttle:10,1')->name('studio.script');
        Route::post('studio/images', 'images')->middleware('throttle:6,1')->name('studio.images');
        Route::post('studio/upload', 'upload')->middleware('throttle:30,1')->name('studio.upload');
        Route::get('studio/sample', 'sample')->middleware('throttle:30,1')->name('studio.sample');
        Route::post('{ad}/cancel', 'cancel')->whereNumber('ad')->name('cancel');
        Route::post('{ad}/export-size', 'exportSize')->whereNumber('ad')->middleware('throttle:6,1')->name('export-size');
        Route::post('/', 'store')->middleware('throttle:6,1')->name('store');
        Route::post('{ad}/retry', 'retry')->whereNumber('ad')->middleware('throttle:6,1')->name('retry');
        Route::delete('{ad}', 'destroy')->whereNumber('ad')->name('destroy');
    });
});

Route::middleware(['auth:vendor', 'permission:store.appearance.manage,vendor'])->prefix('store/appearance/ai-logo')->name('store.appearance.ai-logo.')->controller(AiLogoController::class)->group(function (): void {
    Route::post('generate', 'generate')->middleware('throttle:5,1')->name('generate');
    Route::post('apply', 'apply')->name('apply');
});

Route::middleware('auth:vendor')->prefix('settings/ai-translation')->controller(AiTranslationController::class)->group(function (): void {
    Route::middleware('permission:settings.languages.view,vendor')->group(function (): void {
        Route::get('/', 'index')->name('settings.ai-translation');
        Route::get('status', 'status')->name('settings.ai-translation.status');
        Route::get('history', 'history')->name('settings.ai-translation.history');
    });
    Route::middleware('permission:settings.languages.manage,vendor')->name('settings.ai-translation.')->group(function (): void {
        Route::post('purchase', 'purchase')->middleware('throttle:20,1')->name('purchase');
        Route::get('payments/{payment}/result', 'paymentResult')->whereNumber('payment')->name('payment.result');
        Route::get('payments/{payment}/cancel', 'paymentCancel')->whereNumber('payment')->name('payment.cancel');
        Route::post('parts', 'translatePart')->middleware('throttle:10,1')->name('parts');
        Route::post('runs/{run}/run-again', 'runAgain')->whereNumber('run')->middleware('throttle:10,1')->name('run-again');
        Route::post('runs/{run}/retry', 'retry')->whereNumber('run')->middleware('throttle:10,1')->name('retry');
    });
});

Route::middleware('auth:vendor')->prefix('catalog')->name('catalog.')->group(function (): void {
    Route::controller(ProductAiTranslationController::class)->group(function (): void {
        Route::middleware('permission:catalog.products.manage,vendor')->prefix('products/{product}/ai-translate')->name('products.ai-translate.')->whereNumber('product')->group(function (): void {
            Route::post('preview', 'preview')->middleware('throttle:20,1')->name('preview');
            Route::post('apply', 'apply')->name('apply');
        });

        Route::middleware('permission:catalog.own-products.manage,vendor')->prefix('own-products/{product}/ai-translate')->name('own-products.ai-translate.')->whereNumber('product')->group(function (): void {
            Route::post('preview', 'preview')->middleware('throttle:20,1')->name('preview');
            Route::post('apply', 'apply')->name('apply');
        });
    });

    Route::controller(ProductAiToolsController::class)->group(function (): void {
        Route::middleware('permission:catalog.products.manage,vendor')->prefix('products/{product}')->name('products.')->whereNumber('product')->group(function (): void {
            Route::get('ai-price', 'priceShow')->name('ai-price.show');
            Route::post('ai-price', 'priceFetch')->middleware('throttle:10,1')->name('ai-price');
            Route::get('ai-social', 'socialIndex')->name('ai-social.index');
            Route::post('ai-social', 'socialGenerate')->middleware('throttle:20,1')->name('ai-social');
            Route::put('ai-social/{post}', 'socialUpdate')->whereNumber('post')->name('ai-social.update');
            Route::delete('ai-social/{post}', 'socialDestroy')->whereNumber('post')->name('ai-social.destroy');
        });

        Route::middleware('permission:catalog.own-products.manage,vendor')->prefix('own-products/{product}')->name('own-products.')->whereNumber('product')->group(function (): void {
            Route::get('ai-price', 'priceShow')->name('ai-price.show');
            Route::post('ai-price', 'priceFetch')->middleware('throttle:10,1')->name('ai-price');
            Route::get('ai-social', 'socialIndex')->name('ai-social.index');
            Route::post('ai-social', 'socialGenerate')->middleware('throttle:20,1')->name('ai-social');
            Route::put('ai-social/{post}', 'socialUpdate')->whereNumber('post')->name('ai-social.update');
            Route::delete('ai-social/{post}', 'socialDestroy')->whereNumber('post')->name('ai-social.destroy');
        });
    });

    Route::controller(ProductActionsController::class)->group(function (): void {
        foreach (['products' => 'catalog.products', 'own-products' => 'catalog.own-products'] as $segment => $permission) {
            Route::prefix($segment.'/{product}')->name($segment.'.')->whereNumber('product')->group(function () use ($permission): void {
                Route::middleware('permission:'.$permission.'.view,vendor')->group(function (): void {
                    Route::get('actions/share', 'share')->name('actions.share');
                    Route::post('actions/share/links', 'shareLinks')->middleware('throttle:60,1')->name('actions.share.links');
                });

                Route::middleware('permission:'.$permission.'.manage,vendor')->group(function (): void {
                    Route::get('actions/social', 'social')->name('actions.social');
                    Route::get('actions/price', 'price')->name('actions.price');
                    Route::get('actions/translate', 'translate')->name('actions.translate');
                    Route::get('ai-history/{kind}', 'history')->whereIn('kind', ['social', 'price'])->name('ai-history');
                    Route::delete('ai-history/{kind}/{run}', 'historyDestroy')->whereIn('kind', ['social', 'price'])->whereNumber('run')->name('ai-history.destroy');
                    Route::post('ai-history/{kind}/cancel', 'historyCancel')->whereIn('kind', ['social', 'price'])->name('ai-history.cancel');
                    Route::get('ai-price/overview', 'priceOverview')->name('ai-price.overview');
                    Route::post('ai-price/batch', 'priceBatch')->middleware('throttle:10,1')->name('ai-price.batch');
                    Route::post('ai-price/plan', 'pricePlan')->name('ai-price.plan');
                    Route::post('ai-price/apply', 'priceApply')->middleware('throttle:20,1')->name('ai-price.apply');
                });
            });
        }
    });
});
