<?php

namespace App\Modules\Storefront\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;
use Illuminate\Support\Facades\Route;

/**
 * Built-in storefront pages a menu link can point at (Store design › Menus). Labels
 * (ar/en) are stored on the link when it is saved (content::store_enums.builtin_link).
 */
enum BuiltinStoreLink: string
{
    use HasEnumHelpers;

    case Home = 'home';
    case Categories = 'categories';
    case Offers = 'offers';
    case NewIn = 'new-in';
    case BestSellers = 'best-sellers';
    case TopRated = 'top-rated';
    case Trending = 'trending';
    case Featured = 'featured';
    case Recommended = 'recommended';
    case TrackOrder = 'track-order';
    case Returns = 'returns';
    case Support = 'support';
    case Wishlist = 'wishlist';
    case Account = 'account';
    case Cart = 'cart';
    case Sitemap = 'sitemap';

    public function routeName(): string
    {
        return match ($this) {
            self::Home => 'storefront.home',
            self::Categories => 'storefront.categories.index',
            self::Offers => 'storefront.offers',
            self::NewIn => 'storefront.new-in',
            self::BestSellers => 'storefront.best-sellers',
            self::TopRated => 'storefront.top-rated',
            self::Trending => 'storefront.trending',
            self::Featured => 'storefront.featured',
            self::Recommended => 'storefront.recommended',
            self::TrackOrder => 'storefront.orders.index',
            self::Returns => 'storefront.returns.index',
            self::Support => 'storefront.support.index',
            self::Wishlist => 'storefront.favorites',
            self::Account => 'storefront.account.profile',
            self::Cart => 'storefront.cart',
            self::Sitemap => 'storefront.sitemap',
        };
    }

    /** Storefront URL, or null when the storefront does not offer the page. */
    public function url(): ?string
    {
        return Route::has($this->routeName()) ? route($this->routeName()) : null;
    }

    public static function translationKey(): string
    {
        return 'content::store_enums.builtin_link';
    }
}
