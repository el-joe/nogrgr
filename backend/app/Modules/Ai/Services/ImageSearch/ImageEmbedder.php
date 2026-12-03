<?php

namespace App\Modules\Ai\Services\ImageSearch;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Enums\AiTask;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Services\Providers\AiClientFactory;
use App\Modules\Ai\Services\Providers\AiSession;
use App\Modules\Ai\Support\OpenAiCompatibleClient;

/**
 * Image → vector. With OpenAI (same approach as the old system's image search): the
 * vision model describes the product in the photo in a fixed English shape, then the
 * text is embedded (OpenAI embeddings, reduced dimensions so a store's vectors stay
 * small). With the Python worker (decision #215): CLIP embeds the image itself (512
 * dims, no description). Shopper photos and catalogue images go through the same
 * provider, and every vector is stored under its index key (indexModel()) so vectors of
 * different models are never compared. Ranking stays in PHP (ImageSearchService): the
 * vectors are already read from the database there, and a few thousand 512-float dot
 * products cost less than shipping them to Python.
 */
class ImageEmbedder
{
    public const DIMENSIONS = 256;

    private const PROMPT = 'You index product photos for an online shop\'s visual search. Describe ONLY the main product in the image in English, in one paragraph of at most 60 words: product type, category, shape, main colours, material, pattern, notable details and style. No brand guesses, no background, no marketing words. If there is no product, describe the main object.';

    /** CLIP ViT-B-32 vector size on the worker. */
    public const LOCAL_DIMENSIONS = 512;

    /**
     * Vector of an image on the image-search provider of the session.
     *
     * @return array{description: string, vector: list<float>}
     */
    public function embedWith(AiSession $session, string $binary, string $mime): array
    {
        if ($session->usesWorker(AiAction::ImageSearch)) {
            return ['description' => '', 'vector' => self::normalize($session->worker()->embedImage($binary, $mime)->vector)];
        }

        return $this->embed($session->client(AiAction::ImageSearch), $binary, $mime);
    }

    /**
     * Index key of the current image-search provider: "<model>@<dims>" (stored on every
     * vector, part of its source hash; changing provider or model re-indexes).
     */
    public static function indexModel(): string
    {
        $factory = app(AiClientFactory::class);

        return $factory->usesWorker(AiAction::ImageSearch)
            ? AiTask::Embedding->defaultModel($factory->providerFor(AiAction::ImageSearch)).'@'.self::LOCAL_DIMENSIONS
            : self::embeddingModel().'@'.self::DIMENSIONS;
    }

    /**
     * @return array{description: string, vector: list<float>}
     */
    public function embed(OpenAiCompatibleClient $client, string $binary, string $mime): array
    {
        if ($binary === '') {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Empty image.');
        }

        $description = trim($client->complete([
            ['role' => 'system', 'content' => self::PROMPT],
            ['role' => 'user', 'content' => [
                ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$mime.';base64,'.base64_encode($binary), 'detail' => 'low']],
            ]],
        ], ['temperature' => 0, 'max_tokens' => 160]));

        return ['description' => mb_substr($description, 0, 1000), 'vector' => $this->vector($client, $description)];
    }

    /**
     * @return list<float>
     */
    public function vector(OpenAiCompatibleClient $client, string $text): array
    {
        return self::normalize($client->embedding($text, self::embeddingModel(), self::DIMENSIONS));
    }

    /**
     * Embedding model of the image-search provider (Admin › Integrations › AI).
     */
    public static function embeddingModel(): string
    {
        return app(AiClientFactory::class)->model(AiAction::ImageSearch, AiTask::Embedding);
    }

    /**
     * Unit-length vector rounded to 6 decimals (cosine = dot product).
     *
     * @param  list<float>  $vector
     * @return list<float>
     */
    public static function normalize(array $vector): array
    {
        $norm = sqrt(array_sum(array_map(static fn (float $value): float => $value * $value, $vector)));

        return $norm <= 0.0 ? $vector : array_map(static fn (float $value): float => round($value / $norm, 6), $vector);
    }

    /**
     * Cosine similarity of two vectors (0 when the sizes differ or one is empty).
     *
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public static function cosine(array $a, array $b): float
    {
        $count = count($a);

        if ($count === 0 || $count !== count($b)) {
            return 0.0;
        }

        $dot = 0.0;
        $na = 0.0;
        $nb = 0.0;

        for ($i = 0; $i < $count; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] * $a[$i];
            $nb += $b[$i] * $b[$i];
        }

        return $na <= 0.0 || $nb <= 0.0 ? 0.0 : $dot / (sqrt($na) * sqrt($nb));
    }
}
