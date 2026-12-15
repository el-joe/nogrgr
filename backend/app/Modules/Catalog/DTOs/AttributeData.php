<?php

namespace App\Modules\Catalog\DTOs;

use App\Modules\Catalog\Enums\AttributeDisplayType;
use App\Modules\Catalog\Enums\RecordStatus;
use App\Shared\DTOs\BaseDTO;

/**
 * Admin create / edit of a variant attribute with its ordered options.
 */
final class AttributeData extends BaseDTO
{
    /**
     * @param  array<string, string>  $name
     * @param  list<AttributeOptionData>  $options  rows of the repeater; existing options not listed stay as they are
     * @param  list<int>  $removedOptionIds
     */
    public function __construct(
        public readonly array $name,
        public readonly AttributeDisplayType $displayType,
        public readonly RecordStatus $status,
        public readonly array $options = [],
        public readonly array $removedOptionIds = [],
    ) {}
}
