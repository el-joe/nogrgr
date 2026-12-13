<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Commerce\Services\Payments\StorefrontGatewayService;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Storefront\Services\Appearance\StorefrontAppearance;

/**
 * Footer data of the store (Ecommet 1:573): link columns + bottom bar from Store design ›
 * Menus (StorefrontAppearance), and the "We accept" badges of the payment methods checkout
 * actually offers (StorefrontGatewayService::options(), RQA-SF-002).
 */
class StorefrontShell
{
    /**
     * Footer link columns and bottom-bar links of the store (Store design › Menus). Every
     * theme footer renders these; a store starts with its theme's footer (StoreMenuDefaults).
     *
     * @return array{columns: list<array{key: string, title: string, links: list<array{title: string, url: string, external: bool}>}>, legal: list<array{title: string, url: string, external: bool}>}
     */
    public function footerLinks(): array
    {
        $appearance = app(StorefrontAppearance::class);

        return ['columns' => $appearance->footerColumns(), 'legal' => $appearance->legalLinks()];
    }

    /**
     * @param  bool  $wallets  also list Apple Pay for the gateways that offer it (Ecommet footer, Figma 1:610)
     * @return list<string> badge keys: visa, mastercard, applepay, paypal, cod, tabby, tamara, mada…
     */
    public function paymentBadges(bool $wallets = false): array
    {
        $badges = [];

        // Exactly the methods checkout lists (centrally usable + connected keys; COD is never offered there).
        foreach (app(StorefrontGatewayService::class)->options() as $option) {
            $badges = [...$badges, ...match ($option->code) {
                PaymentGatewayCode::Stripe, PaymentGatewayCode::Tap, PaymentGatewayCode::Moyasar => ['visa', 'mastercard', ...($wallets ? ['applepay'] : [])],
                PaymentGatewayCode::Paymob => ['visa', 'mastercard', 'fawry'],
                PaymentGatewayCode::Myfatoorah => ['visa', 'mastercard'],
                PaymentGatewayCode::Paypal => ['paypal'],
                PaymentGatewayCode::Cod => ['cod'],
                PaymentGatewayCode::Tabby => ['tabby'],
                PaymentGatewayCode::Tamara => ['tamara'],
            }];
        }

        return array_values(array_unique($badges));
    }
}
