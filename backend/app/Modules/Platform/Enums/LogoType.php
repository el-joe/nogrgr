<?php

namespace App\Modules\Platform\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * How the store logo is shown (Appearance › Logo, setup checklist logo step): an uploaded
 * image or a styled text wordmark (old project's logo_mode text|image parity).
 */
enum LogoType: string
{
    use HasEnumHelpers;

    case Image = 'image';
    case Text = 'text';
}
