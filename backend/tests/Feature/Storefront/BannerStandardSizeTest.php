<?php

use App\Modules\Localization\Models\Country;
use App\Modules\Storefront\Events\BannersChanged;
use App\Modules\Storefront\Models\Banner;
use App\Shared\Media\BannerSize;
use App\Shared\Media\Rules\BannerImageSize;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

require_once dirname(__DIR__).'/Commerce/CommerceHelpers.php';

/*
| Standard banner sizes (decision #214): one desktop + one phone size per slot, the same in
| every theme. Uploads must be at least the minimum AND the same shape (±0.5 %); larger
| images of the same shape pass and are downscaled; both images are required.
*/

beforeEach(function (): void {
    Country::factory()->iso('SA')->create();
});

function standardBannerPayload(array $overrides = []): array
{
    return array_merge([
        'title' => ['en' => 'Electronics week', 'ar' => 'أسبوع الإلكترونيات'],
        'placement' => 'home.hero',
        'store_scope' => 'all',
        'is_active' => '1',
    ], $overrides);
}

it('defines one desktop and one phone size per slot with a readable ratio', function (): void {
    expect(BannerSize::Hero->desktop())->toBe([1440, 540])->and(BannerSize::Hero->ratioLabel('desktop'))->toBe('8:3')
        ->and(BannerSize::Hero->phone())->toBe([780, 416])->and(BannerSize::Hero->ratioLabel('phone'))->toBe('15:8')
        ->and(BannerSize::Side->ratioLabel('desktop'))->toBe('9:5')
        ->and(BannerSize::Promo->ratioLabel('desktop'))->toBe('9:4')
        ->and(BannerSize::Promo->ratioLabel('phone'))->toBe('9:5')
        ->and(BannerSize::FlashSale->ratioLabel('desktop'))->toBe('9:1')
        ->and(BannerSize::FlashSale->ratioLabel('phone'))->toBe('15:4');
});

it('accepts the minimum and larger images of the same shape and refuses small or wrong-shaped ones', function (int $width, int $height, ?string $problem): void {
    expect(BannerSize::Hero->problem($width, $height, 'desktop'))->toBe($problem);
})->with([
    'exact minimum' => [1440, 540, null],
    'double' => [2880, 1080, null],
    'larger, rounded' => [2161, 810, null],
    'one pixel short' => [1440, 539, 'small'],
    'too small, right shape' => [1200, 450, 'small'],
    'wrong shape' => [1920, 1080, 'shape'],
]);

it('words the refusal with the required and the uploaded size', function (): void {
    expect(BannerImageSize::message(BannerSize::Hero, 'desktop', 1920, 1080))
        ->toBe(__('ui.banner_image.wrong_shape', ['ratio' => '8:3', 'width' => 1440, 'height' => 540, 'double_width' => 2880, 'double_height' => 1080, 'actual_width' => 1920, 'actual_height' => 1080]))
        ->and(BannerImageSize::message(BannerSize::Hero, 'phone', 390, 208))
        ->toBe(__('ui.banner_image.too_small', ['width' => 780, 'height' => 416, 'actual_width' => 390, 'actual_height' => 208]));
});

it('refuses a wrong-sized desktop or phone image on the admin banner form', function (): void {
    Storage::fake('public');
    $this->actingAs(commerceAdmin(), 'admin');

    $this->postJson($this->centralUrl('/admin/storefront/banners'), standardBannerPayload([
        'image' => [UploadedFile::fake()->image('wide.jpg', 1920, 1080)],
        'mobile_image' => [UploadedFile::fake()->image('small.jpg', 390, 208)],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['image.0', 'mobile_image.0']);

    $this->postJson($this->centralUrl('/admin/storefront/banners'), standardBannerPayload([
        'image' => [UploadedFile::fake()->image('hero.jpg', 1440, 540)],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['mobile_image']);

    // A side image is checked against the side size of the chosen placement.
    $this->postJson($this->centralUrl('/admin/storefront/banners'), standardBannerPayload([
        'placement' => 'home.side',
        'image' => [UploadedFile::fake()->image('hero.jpg', 1440, 540)],
        'mobile_image' => [UploadedFile::fake()->image('m.jpg', 780, 416)],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['image.0']);

    expect(Banner::query()->count())->toBe(0);
});

it('saves exact and larger same-shape images, downscaled, and stops flagging the banner', function (): void {
    Storage::fake('public');
    Event::fake([BannersChanged::class]);
    $this->actingAs(commerceAdmin(), 'admin');

    $this->postJson($this->centralUrl('/admin/storefront/banners'), standardBannerPayload([
        'image' => [UploadedFile::fake()->image('hero.jpg', 2880, 1080)],
        'mobile_image' => [UploadedFile::fake()->image('hero-m.jpg', 780, 416)],
    ]))->assertCreated();

    $banner = Banner::query()->sole();
    expect($banner->image_width)->toBe(1920)->and($banner->image_height)->toBe(720)
        ->and($banner->mobile_image_width)->toBe(780)->and($banner->mobile_image_height)->toBe(416)
        ->and($banner->reuploadNote())->toBeNull();

    $legacy = Banner::factory()->create(['image_width' => 1440, 'image_height' => 280]);
    expect($legacy->reuploadNote())->toBe(__('ui.banner_image.reupload_both', ['desktop' => '1440 × 540', 'phone' => '780 × 416']));

    $rows = $this->getJson($this->centralUrl('/admin/storefront/banners/data?draw=1&start=0&length=100'))->assertOk()->json('data');
    expect(collect($rows)->filter(fn (array $row): bool => str_contains($row['banner'], 'data-banner-reupload')))->toHaveCount(1);
});
