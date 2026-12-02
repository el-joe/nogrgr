<?php

namespace App\Modules\Ai\Services\Providers;

use App\Modules\Ai\DTOs\AiUsageContext;
use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Services\Quota\AiQuotaService;
use App\Modules\Ai\Services\Usage\AiUsageRecorder;
use App\Modules\Ai\Support\OpenAiCompatibleClient;
use Closure;

/**
 * Runner of every metered AI tool (price finder, social posts, AI logo, image search,
 * video ads): checks the store's monthly plan quota, hands the callback an AiSession
 * (clients resolved per action through AiClientFactory — decision #185), and writes
 * exactly one AI usage log row for the run (the row the quota counts) with the provider
 * and model that served it. A failed run writes no row, so it does not use the quota.
 */
class AiActionRunner
{
    public function __construct(
        private readonly AiClientFactory $clients,
        private readonly AiQuotaService $quota,
        private readonly AiUsageRecorder $recorder,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(AiSession): T  $call
     * @return T
     *
     * @throws AiQuotaExceededException|AiRequestException
     */
    public function run(AiAction $action, AiUsageContext $context, Closure $call, ?int $timeout = null): mixed
    {
        if ($context->tenantId !== null) {
            $this->quota->ensureAvailable($context->feature, $context->tenantId);
        }

        $session = new AiSession($this->clients, $action, $timeout);
        $result = $call($session);
        $usage = $session->tokenUsage();
        $config = $this->clients->config($action);
        $this->recorder->recordCall($context, $config->provider->value, $config->model, $usage['prompt'], $usage['completion']);

        return $result;
    }

    /**
     * Chat completion answered as a JSON object (response_format json_object).
     *
     * @param  list<array{role: string, content: mixed}>  $messages
     * @return array<string, mixed>
     */
    public static function json(OpenAiCompatibleClient $client, array $messages, float $temperature = 0.4): array
    {
        $content = $client->complete($messages, ['response_format' => ['type' => 'json_object'], 'temperature' => $temperature]);
        $decoded = json_decode(trim(preg_replace('/^```(?:json)?|```$/m', '', $content) ?? $content), true);

        if (! is_array($decoded)) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Answer is not a JSON object.');
        }

        return $decoded;
    }
}
