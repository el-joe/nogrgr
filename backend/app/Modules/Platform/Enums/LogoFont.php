<?php

namespace App\Modules\Platform\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Text-logo fonts: the exact list of the old project's logo builder (11 Arabic, 12 Latin
 * families). Arabic fonts serve right-to-left languages, Latin fonts left-to-right ones.
 * Self-hosted @fontsource faces, one Vite input per font (cssEntry()), loaded on the
 * storefront only when the store's text logo uses it (no CDN).
 */
enum LogoFont: string
{
    use HasEnumHelpers;

    case Cairo = 'cairo';
    case Tajawal = 'tajawal';
    case Almarai = 'almarai';
    case NotoSansArabic = 'noto_sans_ar';
    case IbmPlexArabic = 'ibm_plex_ar';
    case ReadexPro = 'readex_pro';
    case Lemonada = 'lemonada';
    case Lalezar = 'lalezar';
    case ReemKufi = 'reem_kufi';
    case Amiri = 'amiri';
    case Scheherazade = 'scheherazade';
    case Poppins = 'poppins';
    case Montserrat = 'montserrat';
    case Inter = 'inter';
    case Nunito = 'nunito';
    case DmSans = 'dm_sans';
    case Oswald = 'oswald';
    case Raleway = 'raleway';
    case BebasNeue = 'bebas_neue';
    case SpaceGrotesk = 'space_grotesk';
    case Playfair = 'playfair';
    case Cormorant = 'cormorant';
    case Lora = 'lora';

    public const DEFAULT_ARABIC = self::Cairo;

    public const DEFAULT_LATIN = self::Poppins;

    public function family(): string
    {
        return match ($this) {
            self::Cairo => 'Cairo',
            self::Tajawal => 'Tajawal',
            self::Almarai => 'Almarai',
            self::NotoSansArabic => 'Noto Sans Arabic',
            self::IbmPlexArabic => 'IBM Plex Sans Arabic',
            self::ReadexPro => 'Readex Pro',
            self::Lemonada => 'Lemonada',
            self::Lalezar => 'Lalezar',
            self::ReemKufi => 'Reem Kufi',
            self::Amiri => 'Amiri',
            self::Scheherazade => 'Scheherazade New',
            self::Poppins => 'Poppins',
            self::Montserrat => 'Montserrat',
            self::Inter => 'Inter',
            self::Nunito => 'Nunito',
            self::DmSans => 'DM Sans',
            self::Oswald => 'Oswald',
            self::Raleway => 'Raleway',
            self::BebasNeue => 'Bebas Neue',
            self::SpaceGrotesk => 'Space Grotesk',
            self::Playfair => 'Playfair Display',
            self::Cormorant => 'Cormorant Garamond',
            self::Lora => 'Lora',
        };
    }

    /**
     * Option label (the family name; brand names are not translated).
     */
    public function label(): string
    {
        return $this->family();
    }

    /**
     * CSS font-family stack with the old project's generic fallback.
     */
    public function stack(): string
    {
        $generic = match ($this) {
            self::Lemonada, self::Lalezar, self::BebasNeue => 'cursive',
            self::Amiri, self::Scheherazade, self::Playfair, self::Cormorant, self::Lora => 'serif',
            default => 'sans-serif',
        };

        return "'".$this->family()."', ".$generic;
    }

    /**
     * Display faces that only ship a regular weight (no faux bold).
     */
    public function weight(): int
    {
        return in_array($this, [self::Lalezar, self::BebasNeue], true) ? 400 : 700;
    }

    public function isArabic(): bool
    {
        return in_array($this, [self::Cairo, self::Tajawal, self::Almarai, self::NotoSansArabic, self::IbmPlexArabic, self::ReadexPro, self::Lemonada, self::Lalezar, self::ReemKufi, self::Amiri, self::Scheherazade], true);
    }

    public function cssEntry(): string
    {
        return 'resources/css/storefront/fonts/logo-'.$this->value.'.css';
    }

    /**
     * @return list<self>
     */
    public static function arabic(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $font): bool => $font->isArabic()));
    }

    /**
     * @return list<self>
     */
    public static function latin(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $font): bool => ! $font->isArabic()));
    }
}
