<?php

namespace App\Shared\Media;

/**
 * Where an uploaded image is shown. Each placement decides the box the stored image is
 * fitted into (aspect kept, never cropped, never upscaled: the site renders images with
 * object-contain), the extra smaller copies written next to it and the output format.
 *
 * Box sizes are the largest CSS size of the slot in the storefront themes / panels × 2
 * (retina): product cards are ≤ 300 CSS px wide (Souqify / Elora / Ecommet rails and
 * grids), the product gallery ≤ 600, hero / slider banners span the 1440 Figma frame
 * (1920 covers wide screens at 1×; banner shapes: BannerSize, decision #214), header logos ≤ 240 × 80, panel avatars ≤ 96.
 *
 * Copies are named `<base>-<size>.<ext>` beside the main file (see ImageVariant), and
 * are always written (a copy of a small image equals the main image), so a view can
 * ask for a size without checking the disk.
 */
enum ImagePlacement: string
{
    /** Central / own product gallery images. */
    case Product = 'product';

    /** Variant swatch / gallery image. */
    case ProductVariant = 'product_variant';

    /** Central category thumbnail and store category image. */
    case Category = 'category';

    /** Hero / slider / promo banner, desktop. */
    case Banner = 'banner';

    /** Banner art for phones. */
    case BannerMobile = 'banner_mobile';

    /** Flash sale banner (central and store). */
    case FlashSale = 'flash_sale';

    /** Free image placed in a page-builder section. */
    case PageBuilder = 'page_builder';

    /** Theme preview (full-page screenshot, can be tall). */
    case ThemePreview = 'theme_preview';

    /** Blog post cover. */
    case BlogCover = 'blog_cover';

    /** Platform or store logo (header, panels, footer). */
    case Logo = 'logo';

    /** Shipping company / small brand mark. */
    case SmallLogo = 'small_logo';

    /** Admin / staff avatar. */
    case Avatar = 'avatar';

    /** Video poster frame. */
    case Poster = 'poster';

    /** Favicon: PNG, browsers and OS shortcuts do not all read AVIF icons. */
    case Favicon = 'favicon';

    /** Logo inside e-mails: PNG, mail clients (Gmail, Outlook) do not render AVIF. */
    case MailLogo = 'mail_logo';

    /** Mobile-app splash / launcher art: PNG, consumed by the Flutter build tooling. */
    case AppIcon = 'app_icon';

    /**
     * Box [width, height] the main stored file is fitted into.
     *
     * @return array{0: int, 1: int}
     */
    public function box(): array
    {
        return match ($this) {
            self::Product => [1200, 1200],
            self::ProductVariant => [1000, 1000],
            self::Category => [800, 800],
            /* Standard banner shapes (decision #214): hero 8:3, side 9:5, promo 9:4 — 1920 wide covers 1440 at 1.33×. */
            self::Banner => [1920, 1080],
            self::PageBuilder => [1920, 1920],
            /* Phone art: hero / side 780 × 416, promo 720 × 400, flash sale 780 × 208 (2× the 390 phone). */
            self::BannerMobile => [828, 828],
            /* Flash sale desktop strip 1440 × 160 (9:1). */
            self::FlashSale => [1920, 480],
            self::ThemePreview => [1440, 6000],
            self::BlogCover => [1600, 1600],
            self::Logo => [640, 320],
            self::SmallLogo => [320, 160],
            self::Avatar => [256, 256],
            self::Poster => [1200, 1200],
            self::Favicon => [512, 512],
            self::MailLogo => [600, 200],
            self::AppIcon => [1024, 1024],
        };
    }

    /**
     * Smaller copies written beside the main file: size name => box.
     *
     * @return array<string, array{0: int, 1: int}>
     */
    public function sizes(): array
    {
        return match ($this) {
            self::Product => ['card' => [600, 600], 'thumb' => [240, 240]],
            self::ProductVariant => ['card' => [600, 600], 'thumb' => [160, 160]],
            self::Category => ['thumb' => [240, 240]],
            self::Banner => ['md' => [960, 540]],
            self::PageBuilder => ['md' => [960, 960]],
            self::FlashSale => ['md' => [960, 240]],
            self::ThemePreview => ['card' => [720, 3000]],
            self::BlogCover => ['card' => [720, 720]],
            default => [],
        };
    }

    /**
     * Extra copies in a different format for consumers that cannot read AVIF
     * (social link previews, e-mail): size name => [box, format].
     *
     * @return array<string, array{0: array{0: int, 1: int}, 1: ImageFormat}>
     */
    public function fallbacks(): array
    {
        return match ($this) {
            self::Product, self::BlogCover, self::Banner => ['og' => [[1200, 630], ImageFormat::Jpeg]],
            self::Logo => ['email' => [[600, 200], ImageFormat::Png]],
            default => [],
        };
    }

    public function format(): ImageFormat
    {
        return match ($this) {
            self::Favicon, self::MailLogo, self::AppIcon => ImageFormat::Png,
            default => ImageFormat::Avif,
        };
    }

    /**
     * AVIF quality (0-100). Flat art (logos, previews with UI text) keeps more detail.
     */
    public function quality(): int
    {
        return match ($this) {
            self::Logo, self::SmallLogo, self::ThemePreview, self::Avatar => 70,
            default => 60,
        };
    }
}
