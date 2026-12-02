<?php

namespace App\Modules\Ai\Services\Providers;

use App\Modules\Ai\Contracts\TranslationClient;
use App\Modules\Ai\DTOs\AiAvailability;
use App\Modules\Ai\DTOs\AiProviderConfig;
use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Enums\AiProvider;
use App\Modules\Ai\Enums\AiTask;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Services\Translation\OpenAiCompatibleTranslationClient;
use App\Modules\Ai\Support\OpenAiCompatibleClient;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Enums\IntegrationSection;
use App\Modules\Integrations\Services\IntegrationSettingsService;
use Throwable;

/**
 * The single place an AI client is built (decision #185, generalises the former
 * TranslationClientFactory): every AI call of the project asks for the client of an
 * AiAction and gets the provider the admin chose for that action (Admin › Integrations ›
 * AI) with the model of the action's task. A saved provider that cannot do the action
 * (AiCapabilityMap) is never used: the action's default provider serves instead.
 */
class AiClientFactory
{
    /** @var array<string, AiAvailability> */
    private array $availability = [];

    public function providerFor(AiAction $action): AiProvider
    {
        $saved = AiProvider::tryFrom((string) config($action->configPath()));

        return $saved !== null && AiCapabilityMap::supports($action, $saved) ? $saved : $action->defaultProvider();
    }

    public function config(AiAction $action, ?int $timeout = null): AiProviderConfig
    {
        return AiProviderConfig::fromConfig($this->providerFor($action), $action->task(), $timeout);
    }

    /**
     * @throws AiRequestException when the action's provider cannot do it
     */
    public function client(AiAction $action, ?int $timeout = null): OpenAiCompatibleClient
    {
        $provider = $this->providerFor($action);

        if (! AiCapabilityMap::supports($action, $provider)) {
            throw new AiRequestException(AiErrorType::NotConfigured, (string) AiCapabilityMap::reason($action, $provider));
        }

        return new OpenAiCompatibleClient($this->config($action, $timeout));
    }

    public function translation(AiAction $action): TranslationClient
    {
        return new OpenAiCompatibleTranslationClient($this->client($action));
    }

    /**
     * Model of another task on the action's provider (e.g. the embedding model of image search).
     */
    public function model(AiAction $action, AiTask $task): string
    {
        return AiProviderConfig::model($this->providerFor($action), $task);
    }

    /**
     * Can the action run now? Not when its provider cannot do it, has no key / URL yet,
     * or failed its last connection test. Memoised per request.
     */
    public function availability(AiAction $action): AiAvailability
    {
        return $this->availability[$action->value] ??= $this->resolveAvailability($action);
    }

    public function available(AiAction $action): bool
    {
        return $this->availability($action)->available;
    }

    /**
     * First unavailable action of a list (null = all can run).
     */
    public function firstUnavailable(AiAction ...$actions): ?AiAvailability
    {
        foreach ($actions as $action) {
            if (! $this->available($action)) {
                return $this->availability($action);
            }
        }

        return null;
    }

    public function forgetAvailability(): void
    {
        $this->availability = [];
    }

    private function resolveAvailability(AiAction $action): AiAvailability
    {
        $provider = $this->providerFor($action);
        $unsupported = AiCapabilityMap::reason($action, $provider);

        $reason = match (true) {
            $unsupported !== null => $unsupported,
            ! $this->config($action)->isConfigured() => (string) __('ai::providers.unavailable.not_configured'),
            $this->lastTestFailed($provider) => (string) __('ai::providers.unavailable.connection_failed'),
            default => null,
        };

        return new AiAvailability($action, $provider, $reason === null, $reason);
    }

    private function lastTestFailed(AiProvider $provider): bool
    {
        try {
            return app(IntegrationSettingsService::class)->status(IntegrationSection::Ai, $provider->value) === ConnectionStatus::Failed;
        } catch (Throwable) {
            return false;
        }
    }
}
