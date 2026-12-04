<?php

use App\Modules\Storefront\Http\Controllers\Storefront\Account\BrowsingHistoryController;
use App\Modules\Storefront\Http\Controllers\Storefront\Account\CouponsController;
use App\Modules\Storefront\Http\Controllers\Storefront\Account\CreditController;
use App\Modules\Storefront\Http\Controllers\Storefront\Account\FavoritesController;
use App\Modules\Storefront\Http\Controllers\Storefront\Account\OrderController;
use App\Modules\Storefront\Http\Controllers\Storefront\Account\PaymentMethodsController;
use App\Modules\Storefront\Http\Controllers\Storefront\Account\ReturnController;
use App\Modules\Storefront\Http\Controllers\Storefront\Account\ReviewsController;
use Illuminate\Support\Facades\Route;

/*
| Customer account pages of the theme (sf-account, P7): orders, order details / tracking /
| invoice, returns, wishlist. Signed-in customers only (guests → account login); other
| customers' orders and returns → 404. Required from routes/storefront.php.
*/

Route::middleware('auth:customer')->group(function (): void {
    Route::get('account/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereUuid('order')->name('orders.show');
    Route::get('orders/{order}/tracking', [OrderController::class, 'tracking'])->whereUuid('order')->name('orders.tracking');
    Route::get('orders/{order}/invoice', [OrderController::class, 'invoice'])->whereUuid('order')->name('orders.invoice');
    Route::get('orders/{order}/return', [ReturnController::class, 'create'])->whereUuid('order')->name('returns.create');

    Route::get('account/returns', [ReturnController::class, 'index'])->name('returns.index');
    Route::get('account/returns/{return}', [ReturnController::class, 'show'])->whereNumber('return')->name('returns.show');

    Route::get('account/wishlist', FavoritesController::class)->name('favorites');

    // Account menu pages: reviews, store credit, coupons, browsing history, payment methods.
    Route::get('account/reviews', [ReviewsController::class, 'index'])->name('account.reviews');
    Route::delete('account/reviews/{review}', [ReviewsController::class, 'destroy'])->whereNumber('review')->name('account.reviews.destroy');
    Route::get('account/credit', CreditController::class)->name('account.credit');
    Route::get('account/coupons', CouponsController::class)->name('account.coupons');
    Route::get('account/history', [BrowsingHistoryController::class, 'index'])->name('account.history');
    Route::delete('account/history', [BrowsingHistoryController::class, 'clear'])->name('account.history.clear');
    Route::delete('account/history/{product}', [BrowsingHistoryController::class, 'destroy'])->whereNumber('product')->name('account.history.destroy');
    Route::get('account/payment-methods', [PaymentMethodsController::class, 'index'])->name('account.payment-methods');
    Route::patch('account/payment-methods/{method}/default', [PaymentMethodsController::class, 'default'])->whereNumber('method')->name('account.payment-methods.default');
    Route::delete('account/payment-methods/{method}', [PaymentMethodsController::class, 'destroy'])->whereNumber('method')->name('account.payment-methods.destroy');
});

// Signed invoice link for the app (Store API orders/{order}/invoice): no session needed.
Route::get('orders/{order}/invoice/print', [OrderController::class, 'signedInvoice'])->whereUuid('order')->middleware(['signed:relative', 'throttle:30,1'])->name('orders.invoice.signed');

Route::redirect('favorites', '/account/wishlist')->name('favorites.alias');
