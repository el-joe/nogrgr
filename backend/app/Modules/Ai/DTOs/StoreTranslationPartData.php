<?php

namespace App\Modules\Ai\DTOs;

use App\Modules\Ai\Enums\StoreTranslationScope;
use App\Shared\DTOs\BaseDTO;

/**
 * "Translate one part": the store language to translate into and the chosen parts.
 */
final class StoreTranslationPartData extends BaseDTO
{
    /**
     * @param  list<StoreTranslationScope>  $scopes
     */
    public function __construct(
        public readonly string $languageCode,
        public readonly array $scopes,
    ) {}
}
