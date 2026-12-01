<?php

namespace App\Shared\Media;

/**
 * Encodings the image optimizer writes (GD).
 */
enum ImageFormat: string
{
    case Avif = 'avif';
    case Png = 'png';
    case Jpeg = 'jpg';

    public function extension(): string
    {
        return $this->value;
    }

    public function mime(): string
    {
        return match ($this) {
            self::Avif => 'image/avif',
            self::Png => 'image/png',
            self::Jpeg => 'image/jpeg',
        };
    }
}
