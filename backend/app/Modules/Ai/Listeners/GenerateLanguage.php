<?php

namespace App\Modules\Ai\Listeners;

use App\Modules\Ai\Services\AdminTranslation\AdminTranslationRunService;
use App\Modules\Localization\Events\LanguageGenerationRequested;
use DomainException;

/**
 * "Save and generate with AI" of the admin language form: queues the existing admin
 * runs for the language. A language that cannot be generated (inactive, English) is
 * skipped here; the list's "Generate with AI" action reports that case to the admin.
 */
class GenerateLanguage
{
    public function __construct(private readonly AdminTranslationRunService $runs) {}

    public function handle(LanguageGenerationRequested $event): void
    {
        try {
            $this->runs->queueLanguage($event->languageCode, $event->adminId);
        } catch (DomainException $exception) {
            report($exception);
        }
    }
}
