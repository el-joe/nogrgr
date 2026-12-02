<?php

namespace App\Modules\Ai\Services\Providers;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiTask;
use App\Modules\Ai\Support\OpenAiCompatibleClient;

/**
 * Clients of one metered AI run (AiActionRunner): the client of the run's own action and,
 * for runs made of several actions (a video ad = script + images + voice-over, a social
 * post = caption + image), the client of each other action — every one resolved through
 * AiClientFactory. The runner sums their tokens into the one usage row of the run.
 */
final class AiSession
{
    /** @var array<string, OpenAiCompatibleClient> */
    private array $clients = [];

    public function __construct(
        private readonly AiClientFactory $factory,
        public readonly AiAction $action,
        private readonly ?int $timeout = null,
    ) {}

    public function client(?AiAction $action = null): OpenAiCompatibleClient
    {
        $action ??= $this->action;

        return $this->clients[$action->value] ??= $this->factory->client($action, $this->timeout);
    }

    /**
     * Model of a task on the provider of an action (e.g. embeddings of image search).
     */
    public function model(AiTask $task, ?AiAction $action = null): string
    {
        return $this->factory->model($action ?? $this->action, $task);
    }

    /**
     * @return array{prompt: int, completion: int}
     */
    public function tokenUsage(): array
    {
        $usage = ['prompt' => 0, 'completion' => 0];

        foreach ($this->clients as $client) {
            $used = $client->tokenUsage();
            $usage['prompt'] += $used['prompt'];
            $usage['completion'] += $used['completion'];
        }

        return $usage;
    }
}
