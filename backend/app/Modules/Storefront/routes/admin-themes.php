<?php

use App\Modules\Storefront\Http\Controllers\Admin\ThemeController;
use Illuminate\Support\Facades\Route;

/*
| Surface: admin — names "admin.storefront.*" (decisions #119 / #120):
|   storefront.themes.*          ADM-086 / 086a themes catalogue, {theme} = theme id;
|                                permissions storefront.themes.view | storefront.themes.manage
|   storefront.home-sections.*   ADM-087 home sections per theme (storefront.themes.*)
| Template parts (ADM-088) were removed by the client (decision superseding #120).
*/

Route::middleware('auth:admin')->controller(ThemeController::class)->group(function (): void {
    Route::middleware('permission:storefront.themes.view,admin')->group(function (): void {
        Route::get('storefront/themes', 'index')->name('storefront.themes.index');
        Route::get('storefront/home-sections', 'sections')->name('storefront.home-sections.index');
    });
    Route::middleware('permission:storefront.themes.manage,admin')->group(function (): void {
        Route::prefix('storefront/themes/{theme}')->whereNumber('theme')->name('storefront.themes.')->group(function (): void {
            Route::post('activate', 'activate')->name('activate');
            Route::post('deactivate', 'deactivate')->name('deactivate');
            Route::post('default', 'makeDefault')->name('default');
            Route::get('edit', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::get('countries', 'countries')->name('countries');
            Route::put('countries', 'updateCountries')->name('countries.update');
        });
        Route::put('storefront/home-sections/{theme}', 'updateSections')->whereNumber('theme')->name('storefront.home-sections.update');
        Route::delete('storefront/home-sections/{theme}', 'resetSections')->whereNumber('theme')->name('storefront.home-sections.reset');
    });
});
