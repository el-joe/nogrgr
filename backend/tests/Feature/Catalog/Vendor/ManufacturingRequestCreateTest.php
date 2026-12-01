<?php

use App\Modules\Catalog\Enums\ManufacturingRequestStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Requests\ManufacturingRequest;
use App\Modules\Catalog\Models\Requests\RequestAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| Add request (Figma 12:16096, BA §3.2): the manufacturing form — product name*, quantity,
| description*, linked store product (Select2 ajax), reference URL, images — validation,
| files on the opening message, permission requests.manufacturing.manage.
*/

beforeEach(function (): void {
    Storage::fake('central');
    Notification::fake();
    [$this->tenant, $this->owner] = catalogStore();
    $this->url = $this->tenantUrl($this->tenant, 'admin/requests/manufacturing');
});

it('validates the required fields, quantity, linked product, URL and files', function (): void {
    [$beta] = catalogStore('beta');
    $foreign = storeProduct($beta, Product::factory()->create()->id);

    $this->actingAsVendor($this->owner, $this->tenant)->post($this->url, [
        'quantity' => -3,
        'product_id' => $foreign->id,
        'url' => 'javascript:alert(1)',
        'files' => [UploadedFile::fake()->create('virus.exe', 10)],
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subject', 'notes', 'quantity', 'product_id', 'url', 'files.0']);

    expect(ManufacturingRequest::withoutTenantScope()->count())->toBe(0);
});

it('creates the request with the reference URL, linked product and images', function (): void {
    $central = Product::factory()->create();
    $product = storeProduct($this->tenant, $central->id);

    $this->actingAsVendor($this->owner, $this->tenant)->post($this->url, [
        'subject' => 'Branded water bottle',
        'quantity' => 250,
        'notes' => 'Matte black, laser logo.',
        'product_id' => $product->id,
        'url' => 'https://example.com/bottle',
        'files' => [UploadedFile::fake()->image('logo.png', 200, 200)],
    ], ['Accept' => 'application/json'])->assertCreated();

    $request = ManufacturingRequest::withoutTenantScope()->sole();
    expect($request->tenant_id)->toBe($this->tenant->id)
        ->and($request->product_id)->toBe($central->id)
        ->and($request->reference_url)->toBe('https://example.com/bottle')
        ->and($request->quantity)->toBe(250)
        ->and($request->status)->toBe(ManufacturingRequestStatus::Requested)
        ->and(RequestAttachment::query()->count())->toBe(1);
});

it('needs requests.manufacturing.manage', function (): void {
    $viewer = catalogStaff($this->tenant, ['requests.manufacturing.view']);

    $this->actingAsVendor($viewer, $this->tenant)->get($this->url.'/create')->assertForbidden();
    $this->actingAsVendor($viewer, $this->tenant)->postJson($this->url, ['subject' => 'Mug', 'quantity' => 1, 'notes' => 'x'])->assertForbidden();
});
