<?php

use App\Modules\Identity\Http\Controllers\Vendor\ImpersonationController;
use App\Modules\Platform\Http\Controllers\PanelBadgeController;
use App\Modules\Platform\Http\Controllers\Vendor\ComplianceController;
use App\Modules\Platform\Http\Controllers\Vendor\DashboardController;
use App\Modules\Platform\Http\Controllers\Vendor\DomainSettingsController;
use App\Modules\Platform\Http\Controllers\Vendor\GeneralSettingsController;
use App\Modules\Platform\Http\Controllers\Vendor\OnboardingController;
use App\Modules\Platform\Http\Controllers\Vendor\SetupWizardController;
use App\Modules\Platform\Http\Controllers\Vendor\UiKitController;
use App\Shared\Navigation\PanelBadges;
use Illuminate\Support\Facades\Route;

/*
| Surface: vendor panel — mounted twice from this one file:
|   store host    {store-domain}/admin/...     (names vendor.*)
|   central host  {central}/tenant/{store}/... (names vendor-central.*)
| Link with vendor_route('dashboard'); never name vendor.* routes directly.
*/

Route::middleware(['auth:vendor', 'permission:dashboard.view,vendor'])->group(function (): void {
    Route::get('/', [DashboardController::class, 'home'])->name('home');
    Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');
    Route::get('dashboard/widgets/{widget}', [DashboardController::class, 'widget'])->where('widget', '[a-z_]+')->middleware('throttle:120,1')->name('dashboard.widget');
    Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding');
    /* Hide / show the dashboard setup checklist for the signed-in member (decision #159). */
    Route::post('onboarding/checklist/hide', [OnboardingController::class, 'hideChecklist'])->middleware('throttle:30,1')->name('onboarding.checklist.hide');
    Route::post('onboarding/checklist/show', [OnboardingController::class, 'showChecklist'])->middleware('throttle:30,1')->name('onboarding.checklist.show');
});

/* Sidebar badge counts (live refresh); each counter checks the member's own permissions. */
Route::get('panel/badges', [PanelBadgeController::class, 'vendor'])->middleware(['auth:vendor', 'can:'.PanelBadges::ABILITY, 'throttle:60,1'])->name('panel.badges');

/* Setup checklist "Default pages reviewed" (decision #159), from Store › Pages. */
Route::middleware(['auth:vendor', 'permission:store.pages.manage,vendor', 'throttle:30,1'])
    ->post('onboarding/pages-reviewed', [OnboardingController::class, 'markPagesReviewed'])
    ->name('onboarding.pages-reviewed');

Route::middleware(['auth:vendor', 'permission:onboarding.manage,vendor'])->prefix('onboarding')->name('onboarding.')->group(function (): void {
    Route::post('tour/complete', [OnboardingController::class, 'completeTour'])->name('tour.complete');
    Route::post('tour/dismiss', [OnboardingController::class, 'dismissTour'])->name('tour.dismiss');
});

Route::middleware(['auth:vendor', 'permission:settings.store.manage,vendor', 'throttle:20,1'])
    ->post('onboarding/logo', [OnboardingController::class, 'uploadLogo'])
    ->name('onboarding.logo');

/* Setup wizard (VEN-007, 82:99932): countries → languages → theme → launch. */
Route::middleware(['auth:vendor', 'permission:onboarding.manage,vendor'])->prefix('onboarding/setup')->name('onboarding.setup')->controller(SetupWizardController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::post('countries', 'saveCountries')->middleware('throttle:20,1')->name('.countries');
    Route::post('launch', 'launch')->name('.launch');
});

Route::middleware(['auth:vendor', 'permission:settings.languages.manage,vendor'])->prefix('onboarding/setup/languages')->name('onboarding.setup.languages.')->controller(SetupWizardController::class)->group(function (): void {
    Route::post('{language}/purchase', 'purchaseLanguage')->whereNumber('language')->middleware('throttle:20,1')->name('purchase');
    Route::get('payments/{payment}/result', 'languagePaymentResult')->whereNumber('payment')->name('payment.result');
    Route::get('payments/{payment}/cancel', 'languagePaymentCancel')->whereNumber('payment')->name('payment.cancel');
});

/* Impersonation "End session" (VEN-005): sign-out-like, only needs the vendor session. */
Route::middleware('auth:vendor')->post('impersonation/leave', [ImpersonationController::class, 'leave'])->name('impersonation.leave');

/*
| Settings › Compliance center (VEN-084): vendor.settings.compliance.* — the store's central
| KYC profile (same record the admin reviews). {document} = compliance document id of the
| current store; {country} = active central country id (Select2 city options).
*/
Route::middleware('auth:vendor')->prefix('settings/compliance')->name('settings.compliance.')->controller(ComplianceController::class)->group(function (): void {
    Route::middleware('permission:settings.compliance.view,vendor')->group(function (): void {
        Route::get('/', 'edit')->name('edit');
        Route::get('cities-by-country/{country}', 'cities')->whereNumber('country')->name('cities');
        Route::get('documents/{document}', 'document')->whereNumber('document')->name('documents.show');
    });

    Route::middleware(['permission:settings.compliance.manage,vendor', 'throttle:30,1'])->group(function (): void {
        Route::post('/', 'update')->name('update');
        Route::post('submit', 'submit')->name('submit');
        Route::delete('documents/{document}', 'destroyDocument')->whereNumber('document')->name('documents.destroy');
    });
});

/*
| Settings › General (VEN-071 / 071a / 071b): vendor.settings.general* — store card and
| the countries / categories change requests ({type} = countries | categories).
*/
Route::middleware('auth:vendor')->prefix('settings/general')->controller(GeneralSettingsController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:settings.general.view,vendor')->name('settings.general');
    Route::middleware('permission:settings.general.manage,vendor')->name('settings.general.')->group(function (): void {
        Route::put('/', 'update')->middleware('throttle:30,1')->name('update');
        Route::post('requests/{type}', 'requestChange')->whereIn('type', ['countries', 'categories'])->middleware('throttle:10,1')->name('request');
    });
});

/*
| Settings › Domains (VEN-082 / 082a): vendor.settings.domains* — sub-domain + custom
| domains, DNS records, re-check, verify & connect, primary, remove.
*/
Route::middleware('auth:vendor')->prefix('settings/domains')->name('settings.domains.')->controller(DomainSettingsController::class)->group(function (): void {
    Route::middleware('permission:settings.domains.view,vendor')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('data', 'data')->name('data');
        Route::get('{domain}', 'show')->whereNumber('domain')->name('show');
    });
    Route::middleware('permission:settings.domains.manage,vendor')->group(function (): void {
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::post('{domain}/check', 'check')->whereNumber('domain')->middleware('throttle:10,1')->name('check');
        Route::post('{domain}/connect', 'connect')->whereNumber('domain')->middleware('throttle:20,1')->name('connect');
        Route::post('primary/{domain}', 'primary')->whereNumber('domain')->middleware('throttle:20,1')->name('primary');
        Route::delete('{domain}', 'destroy')->whereNumber('domain')->middleware('throttle:20,1')->name('destroy');
    });
});

/*
| Vendor UI kit (VEN-093, decision #116): vendor.ui-kit* — internal page, gate
| vendor.ui-kit.view (impersonating platform admins / the internal ui-kit.view).
*/
Route::middleware(['auth:vendor', 'can:vendor.ui-kit.view'])->prefix('ui-kit')->name('ui-kit')->controller(UiKitController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::get('table', 'table')->name('.table');
    Route::post('form', 'submit')->middleware('throttle:30,1')->name('.form');
});
