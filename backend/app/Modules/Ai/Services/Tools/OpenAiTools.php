<?php

namespace App\Modules\Ai\Services\Tools;

use Illuminate\Support\Facades\Route;

/**
 * Storefront flag kept under its historical name because theme templates call it:
 * "search by image" is offered whenever the route exists (client: every theme header shows the camera). Everything else that lived here moved
 * to Services\Providers (AiActionRunner, AiClientFactory).
 */
class OpenAiTools
{
    public static function storefrontImageSearch(): bool
    {
        // Always offered: the modal shows its own 'unavailable' state when no provider is set up (ImageSearchController answers 503).
        return Route::has('storefront.search.image');
    }
}
