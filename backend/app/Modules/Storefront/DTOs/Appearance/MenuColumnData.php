<?php

namespace App\Modules\Storefront\DTOs\Appearance;

/**
 * Footer column input (Store design › Menus): title per language.
 */
final readonly class MenuColumnData
{
    /**
     * @param  array<string, string>  $title  locale => text
     */
    public function __construct(public array $title) {}
}
