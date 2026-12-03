<?php

namespace App\Modules\Ai\Services\Providers;

use App\Modules\Ai\DTOs\Worker\SpeechAudioData;
use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiTask;
use App\Modules\Ai\Services\Worker\PythonWorkerClient;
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

    public function usesWorker(?AiAction $action = null): bool
    {
        return $this->factory->usesWorker($action ?? $this->action);
    }

    public function worker(): PythonWorkerClient
    {
        return $this->factory->worker();
    }

    /**
     * Images of an image action on its provider: OpenAI images (edits when a reference
     * photo is given) or the local ComfyUI through the worker (image to image with the
     * reference) — decision #215. Raw PNG binaries.
     *
     * @param  array{binary: string, mime: string}|null  $reference
     * @return list<string>
     */
    public function images(AiAction $action, string $prompt, string $size = '1024x1024', int $count = 1, ?array $reference = null): array
    {
        if ($this->usesWorker($action)) {
            [$width, $height] = PythonWorkerClient::dimensions($size);
            $negative = 'text, letters, watermark, logo, blurry, low quality, distorted';

            return $this->worker()->generateImages($prompt, $width, $height, $count, $reference['binary'] ?? null, $negative)->images;
        }

        $client = $this->client($action);
        $model = $client->config()->model;

        if ($reference !== null && $count === 1) {
            return [$client->editImage($reference['binary'], $reference['mime'], $prompt, $model, $size)];
        }

        return $client->images($prompt, $model, $count, $size);
    }

    /**
     * Spoken audio of a speech action: OpenAI TTS (MP3) or Piper on the worker (MP3 / WAV).
     */
    public function speech(AiAction $action, string $text, string $locale, ?string $voice, ?string $instructions = null): SpeechAudioData
    {
        if ($this->usesWorker($action)) {
            return $this->worker()->speech($text, $locale);
        }

        $client = $this->client($action);

        return new SpeechAudioData($client->speech($text, (string) $voice, $client->config()->model, $instructions), 'mp3', $voice);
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
