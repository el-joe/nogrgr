<?php

use App\Modules\Notifications\Http\Controllers\Storefront\CustomerNotificationController;
use Illuminate\Support\Facades\Route;

/*
| Surface: storefront — the customer notification centre on the store host
| ({store}/account/inbox, names "storefront.account.inbox*"). Signed-in customers only
| (guests → account login); rows are always read through the customer's own scope, so
| another customer's id answers 404. `account/notifications` stays the e-mail / push switches.
*/

Route::middleware('auth:customer')->prefix('account/inbox')->name('account.inbox')->group(function (): void {
    Route::get('/', [CustomerNotificationController::class, 'index']);
    Route::post('read-all', [CustomerNotificationController::class, 'readAll'])->middleware('throttle:30,1')->name('.read-all');
    Route::get('{notification}', [CustomerNotificationController::class, 'open'])->whereUuid('notification')->name('.open');
});
