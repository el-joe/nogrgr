<?php

namespace App\Modules\Localization\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The admin saved a language with "Save and generate with AI" (decision #184): the Ai
 * module queues its admin translation runs (catalogue + static texts) for the language.
 */
final class LanguageGenerationRequested
{
    use Dispatchable;

    public function __construct(
        public readonly string $languageCode,
        public readonly ?int $adminId = null,
    ) {}
}
