<?php

namespace App\Modules\Ai\Services\Tools;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Services\Providers\AiClientFactory;
use Illuminate\Support\Facades\Route;

/**
 * Storefront flag kept under its historical name because theme templates call it:
 * "search by image" is offered when the route exists and the image-search action can run
 * (AiClientFactory::availability, decision #185). Everything else that lived here moved
 * to Services\Providers (AiActionRunner, AiClientFactory).
 */
class OpenAiTools
{
    public static function storefrontImageSearch(): bool
    {
        return Route::has('storefront.search.image') && app(AiClientFactory::class)->available(AiAction::ImageSearch);
    }
}
