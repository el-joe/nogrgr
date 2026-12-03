<?php

namespace App\Modules\Ai\DTOs\Worker;

use App\Shared\DTOs\BaseDTO;

/**
 * CLIP vector of one image (unit length) and the model id it belongs to: vectors of
 * different models are never compared (ImageEmbeddingRepository filters by model).
 */
final class ImageEmbeddingData extends BaseDTO
{
    /**
     * @param  list<float>  $vector
     */
    public function __construct(
        public readonly array $vector,
        public readonly string $model,
    ) {}

    public function dims(): int
    {
        return count($this->vector);
    }
}
