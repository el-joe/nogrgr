<?php

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Platform\Enums\RegistrationStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Jobs\ProvisionTenant;
use App\Modules\Platform\Models\DomainRequest;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\VendorRegistration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

require_once __DIR__.'/../Vendors/VendorHelpers.php';

/*
| WEB-018 / 018a: the signed completion link (invalid / expired / used states), the
| account step, the store step and the live availability check.
*/

/**
 * @param  array<string, mixed>  $attributes
 * @return array{0: VendorRegistration, 1: string}
 */
function completionRegistration(array $attributes = []): array
{
    $token = Str::random(48);
    $registration = VendorRegistration::factory()->create(array_merge([
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(3),
        'owner_name' => null,
        'store_name' => null,
        'slug' => null,
    ], $attributes));

    return [$registration, $token];
}

function completionLink(string $token, ?Carbon $expiresAt = null): string
{
    return URL::temporarySignedRoute('central.register.complete', $expiresAt ?? now()->addDays(3), ['token' => $token]);
}

/**
 * @return array{0: VendorRegistration, 1: string}
 */
function accountReadyRegistration(array $attributes = []): array
{
    return completionRegistration(array_merge([
        'status' => RegistrationStatus::Incomplete,
        'owner_name' => 'Mohamed Saleh',
        'password' => 'secret-pass-123',
    ], $attributes));
}

/**
 * @return array<string, mixed>
 */
function storePayload(string $token, array $overrides = []): array
{
    return array_merge([
        'token' => $token,
        'store_name' => 'Megz Kids',
        'slug' => 'megzkids-'.Str::lower(Str::random(5)),
        'domain_type' => 'subdomain',
        'custom_domain' => '',
        'profit_percent' => '25.5',
    ], $overrides);
}

describe('completion link', function (): void {
    it('renders the invalid state for a tampered signature', function (): void {
        [, $token] = completionRegistration();

        $this->get(completionLink($token).'x')
            ->assertOk()
            ->assertSee('data-link-state="invalid"', false)
            ->assertSee(__('platform::register.link.invalid.alert'));
    });

    it('renders the invalid state for an unsigned link', function (): void {
        [, $token] = completionRegistration();

        $this->get(route('central.register.complete', ['token' => $token]))
            ->assertOk()
            ->assertSee('data-link-state="invalid"', false);
    });

    it('renders the invalid state for an unknown token', function (): void {
        $this->get(completionLink(Str::random(48)))
            ->assertOk()
            ->assertSee('data-link-state="invalid"', false);
    });

    it('renders the expired state for an expired registration or link', function (): void {
        [, $token] = completionRegistration(['expires_at' => now()->subHour()]);

        $this->get(completionLink($token, now()->subHour()))
            ->assertOk()
            ->assertSee('data-link-state="expired"', false)
            ->assertSee(__('platform::register.link.expired.alert'));
    });

    it('renders the used state for a completed registration', function (): void {
        [, $token] = completionRegistration(['status' => RegistrationStatus::Completed, 'slug' => 'megz-used']);

        $this->get(completionLink($token))
            ->assertOk()
            ->assertSee('data-link-state="used"', false)
            ->assertSee(route('central.tenant.login', ['store' => 'megz-used']), false);
    });

    it('marks the e-mail verified and shows the account step on first visit', function (): void {
        [$registration, $token] = completionRegistration(['phone' => '+966551234567']);

        $page = $this->get(completionLink($token).'&lang=ar')
            ->assertOk()
            ->assertSee(__('platform::register.account.title', [], 'ar'))
            ->assertSee($registration->email)
            ->assertSee('+966551234567')
            ->assertSee('dir="rtl"', false)
            ->assertSee('data-page="register-account"', false);

        // QA-P2-008: plan and payment show as finished on the account step.
        expect(substr_count((string) $page->getContent(), '('.__('platform::register.steps.done', [], 'ar').')'))->toBe(2);

        $registration->refresh();
        expect($registration->status)->toBe(RegistrationStatus::Incomplete)
            ->and($registration->email_verified_at)->not->toBeNull();
    });

    it('shows the store step once the account is saved', function (): void {
        [, $token] = accountReadyRegistration();

        $this->get(completionLink($token))
            ->assertOk()
            ->assertSee(__('platform::register.store.title'))
            ->assertSee('data-page="register-store"', false)
            ->assertDontSee('categor', false);
    });
});

describe('account step', function (): void {
    it('validates name, password confirmation and terms', function (): void {
        [$registration, $token] = completionRegistration();
        $link = completionLink($token);

        $this->from($link)->post(route('central.register.complete.account'), [
            'token' => $token,
            'name' => '',
            'password' => 'short',
            'password_confirmation' => 'other',
        ])->assertRedirect($link)->assertSessionHasErrors(['name', 'password', 'terms']);

        $this->from($link)->post(route('central.register.complete.account'), [
            'token' => $token,
            'name' => str_repeat('a', 121),
            'password' => 'secret-pass-123',
            'password_confirmation' => 'secret-pass-124',
            'terms' => '1',
        ])->assertSessionHasErrors(['name', 'password']);

        expect($registration->refresh()->password)->toBeNull();
    });

    it('does not ask for the terms again when sign-up already recorded them, and keeps that acceptance', function (): void {
        $acceptedAt = now()->subDay()->toIso8601String();
        [$registration, $token] = completionRegistration([
            'status' => RegistrationStatus::Incomplete,
            'meta' => ['compliance_accepted_at' => $acceptedAt],
        ]);

        $this->get(completionLink($token))->assertOk()->assertDontSee('name="terms"', false);

        $this->post(route('central.register.complete.account'), [
            'token' => $token,
            'name' => 'Mohamed Saleh',
            'password' => 'secret-pass-123',
            'password_confirmation' => 'secret-pass-123',
        ])->assertRedirect()->assertSessionHasNoErrors();

        expect($registration->refresh()->owner_name)->toBe('Mohamed Saleh')
            ->and($registration->meta['compliance_accepted_at'])->toBe($acceptedAt);
    });

    it('records the terms acceptance on the account step when sign-up did not', function (): void {
        [$registration, $token] = completionRegistration(['status' => RegistrationStatus::Incomplete, 'meta' => null]);

        $this->get(completionLink($token))->assertOk()->assertSee('name="terms"', false);

        $this->post(route('central.register.complete.account'), [
            'token' => $token,
            'name' => 'Mohamed Saleh',
            'password' => 'secret-pass-123',
            'password_confirmation' => 'secret-pass-123',
            'terms' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        expect($registration->refresh()->hasAcceptedTerms())->toBeTrue();
    });

    it('saves the owner name and a hashed password, then shows the store step', function (): void {
        [$registration, $token] = completionRegistration(['status' => RegistrationStatus::Incomplete]);

        $response = $this->post(route('central.register.complete.account'), [
            'token' => $token,
            'name' => 'Mohamed Saleh',
            'password' => 'secret-pass-123',
            'password_confirmation' => 'secret-pass-123',
            'terms' => '1',
        ]);

        $response->assertRedirect()->assertSessionHas('success');
        $registration->refresh();

        expect($registration->owner_name)->toBe('Mohamed Saleh')
            ->and($registration->getRawOriginal('password'))->not->toBe('secret-pass-123')
            ->and(Hash::check('secret-pass-123', $registration->getRawOriginal('password')))->toBeTrue();

        $this->get($response->headers->get('Location'))->assertOk()->assertSee(__('platform::register.store.title'));
    });

    it('sends an expired registration back to the expired state', function (): void {
        [$registration, $token] = completionRegistration(['expires_at' => now()->subMinute()]);

        $response = $this->post(route('central.register.complete.account'), [
            'token' => $token,
            'name' => 'Mohamed Saleh',
            'password' => 'secret-pass-123',
            'password_confirmation' => 'secret-pass-123',
            'terms' => '1',
        ]);

        $response->assertRedirect();
        expect($registration->refresh()->owner_name)->toBeNull();
        $this->get($response->headers->get('Location'))->assertSee('data-link-state="expired"', false);
    });

    it('sends an unknown token to the invalid state', function (): void {
        $response = $this->post(route('central.register.complete.account'), [
            'token' => Str::random(48),
            'name' => 'Mohamed Saleh',
            'password' => 'secret-pass-123',
            'password_confirmation' => 'secret-pass-123',
            'terms' => '1',
        ]);

        $this->get($response->assertRedirect()->headers->get('Location'))->assertSee('data-link-state="invalid"', false);
    });
});

describe('store step', function (): void {
    it('requires the store fields and a valid profit percent', function (): void {
        [, $token] = accountReadyRegistration();

        $this->post(route('central.register.complete.store'), ['token' => $token, 'domain_type' => 'subdomain'])
            ->assertSessionHasErrors(['store_name', 'slug', 'profit_percent']);

        foreach (['1000.5', '-1', '12.345', 'abc'] as $profit) {
            $this->post(route('central.register.complete.store'), storePayload($token, ['profit_percent' => $profit]))
                ->assertSessionHasErrors('profit_percent');
        }

        $this->post(route('central.register.complete.store'), storePayload($token, ['domain_type' => 'other']))
            ->assertSessionHasErrors('domain_type');
    });

    it('refuses a slug taken by a store or reserved', function (): void {
        [, $token] = accountReadyRegistration();
        vendorsTenant(['slug' => 'megz']);

        $this->post(route('central.register.complete.store'), storePayload($token, ['slug' => 'megz']))
            ->assertSessionHasErrors(['slug' => __('platform::register.store.taken_try', [
                'host' => 'megz.'.config('tenancy.base_domain'),
                'suggestions' => 'megz-store '.__('platform::register.store.or').' megz-shop',
            ])]);

        $this->post(route('central.register.complete.store'), storePayload($token, ['slug' => 'login']))
            ->assertSessionHasErrors('slug');

        $this->post(route('central.register.complete.store'), storePayload($token, ['slug' => '-bad-']))
            ->assertSessionHasErrors('slug');

        expect(Tenant::query()->count())->toBe(1);
    });

    it('validates the custom domain', function (): void {
        [, $token] = accountReadyRegistration();
        $tenant = vendorsTenant();
        DomainRequest::query()->create(['tenant_id' => $tenant->id, 'host' => 'taken-shop.com', 'verification_token' => Str::random(32)]);

        $this->post(route('central.register.complete.store'), storePayload($token, ['domain_type' => 'custom', 'custom_domain' => '']))
            ->assertSessionHasErrors('custom_domain');
        $this->post(route('central.register.complete.store'), storePayload($token, ['domain_type' => 'custom', 'custom_domain' => 'https://Taken-Shop.com/']))
            ->assertSessionHasErrors(['custom_domain' => __('platform::register.store.domain_taken', ['host' => 'taken-shop.com'])]);
        $this->post(route('central.register.complete.store'), storePayload($token, ['domain_type' => 'custom', 'custom_domain' => 'not a domain']))
            ->assertSessionHasErrors('custom_domain');
        $this->post(route('central.register.complete.store'), storePayload($token, ['domain_type' => 'custom', 'custom_domain' => 'shop.'.config('tenancy.base_domain')]))
            ->assertSessionHasErrors('custom_domain');
    });

    it('provisions the store and redirects to the provisioning page', function (): void {
        Queue::fake();
        [$registration, $token] = accountReadyRegistration();

        $response = $this->post(route('central.register.complete.store'), storePayload($token, [
            'slug' => 'MegzKids',
            'domain_type' => 'custom',
            'custom_domain' => 'Shop.MegzKids.com',
        ]));

        $registration->refresh();
        $tenant = Tenant::query()->findOrFail($registration->tenant_id);

        expect($response->headers->get('Location'))->toContain('/register/provisioning/'.$registration->id)->toContain('signature=')
            ->and($registration->status)->toBe(RegistrationStatus::Completed)
            ->and($registration->slug)->toBe('megzkids')
            ->and($registration->custom_domain)->toBe('shop.megzkids.com')
            ->and($registration->profit_percent_bps)->toBe(2550)
            ->and($tenant->status)->toBe(TenantStatus::Pending)
            ->and($tenant->owner_name)->toBe('Mohamed Saleh');

        Queue::assertPushed(ProvisionTenant::class, fn (ProvisionTenant $job): bool => $job->tenantId === $tenant->id);
    });

    it('offers the active top-level categories in ar / en with search (QA-P2-005)', function (): void {
        $kids = Category::factory()->create(['name' => ['en' => 'Kids & baby', 'ar' => 'الأطفال والرضع']]);
        $strollers = Category::factory()->childOf($kids)->create(['name' => ['en' => 'Strollers', 'ar' => 'عربات']]);
        Product::factory()->inCategory($strollers)->create();
        Category::factory()->inactive()->create(['name' => ['en' => 'Archived', 'ar' => 'مؤرشف']]);
        [, $token] = accountReadyRegistration();

        $this->get(completionLink($token))
            ->assertOk()
            ->assertSee('name="category_ids[]"', false)
            ->assertSee('data-select', false)
            ->assertSee('Kids &amp; baby', false)
            ->assertDontSee('Strollers')
            ->assertDontSee('Archived');

        $this->get(completionLink($token).'&lang=ar')->assertOk()->assertSee('الأطفال والرضع');
    });

    it('requires a valid category and stores the choice on the sign-up and the store (QA-P2-005)', function (): void {
        Queue::fake();
        $kids = Category::factory()->create();
        $toys = Category::factory()->create();
        $child = Category::factory()->childOf($kids)->create();
        $inactive = Category::factory()->inactive()->create();
        foreach ([$kids, $toys, $child, $inactive] as $category) {
            Product::factory()->inCategory($category)->create();
        }
        [$registration, $token] = accountReadyRegistration();

        $this->post(route('central.register.complete.store'), storePayload($token))->assertSessionHasErrors('category_ids');

        foreach ([$child->id, $inactive->id, 999999] as $invalid) {
            $this->post(route('central.register.complete.store'), storePayload($token, ['category_ids' => [$kids->id, $invalid]]))
                ->assertSessionHasErrors('category_ids.1');
        }

        $this->post(route('central.register.complete.store'), storePayload($token, ['category_ids' => [(string) $kids->id, (string) $toys->id]]))
            ->assertRedirect();

        $registration->refresh();
        $tenant = Tenant::query()->findOrFail($registration->tenant_id);

        expect($registration->selling_category_ids)->toBe([$kids->id, $toys->id])
            ->and($tenant->selling_category_ids)->toBe([$kids->id, $toys->id]);
    });

    it('does not require categories while the catalog has none', function (): void {
        Queue::fake();
        [$registration, $token] = accountReadyRegistration();

        $this->post(route('central.register.complete.store'), storePayload($token))->assertRedirect()->assertSessionHasNoErrors();

        expect($registration->refresh()->selling_category_ids)->toBeNull();
    });

    it('ignores the custom domain on the sub-domain option', function (): void {
        Queue::fake();
        [$registration, $token] = accountReadyRegistration();

        $this->post(route('central.register.complete.store'), storePayload($token, ['custom_domain' => 'ignored.com']))
            ->assertRedirect();

        expect($registration->refresh()->custom_domain)->toBeNull();
    });

    it('returns to the form with the message when the account step is missing', function (): void {
        Queue::fake();
        [, $token] = completionRegistration(['status' => RegistrationStatus::Incomplete]);
        $link = completionLink($token);

        $this->from($link)->post(route('central.register.complete.store'), storePayload($token))
            ->assertRedirect($link)
            ->assertSessionHas('error', __('platform::messages.account_step_missing'));

        Queue::assertNothingPushed();
    });

    it('sends an expired registration back to the expired state', function (): void {
        Queue::fake();
        [, $token] = accountReadyRegistration(['expires_at' => now()->subMinute()]);

        $response = $this->post(route('central.register.complete.store'), storePayload($token));

        $this->get($response->assertRedirect()->headers->get('Location'))->assertSee('data-link-state="expired"', false);
        Queue::assertNothingPushed();
    });
});

describe('availability', function (): void {
    it('reports a free, taken or invalid store address', function (): void {
        [, $token] = accountReadyRegistration();
        vendorsTenant(['slug' => 'megz']);
        $base = config('tenancy.base_domain');

        $this->getJson(route('central.register.availability', ['token' => $token, 'slug' => 'MegzKids']))
            ->assertOk()
            ->assertExactJson(['available' => true, 'message' => __('platform::register.store.available', ['host' => 'megzkids.'.$base])]);

        $this->getJson(route('central.register.availability', ['token' => $token, 'slug' => 'megz']))
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'megz-store'));

        $this->getJson(route('central.register.availability', ['token' => $token, 'slug' => 'login']))
            ->assertJsonPath('available', false);
    });

    it('reports custom domain availability and the DNS records', function (): void {
        [, $token] = accountReadyRegistration();
        $base = config('tenancy.base_domain');
        fakeDns(['shop.megzkids.com|CNAME' => ['megzkids.'.$base]]);

        $this->getJson(route('central.register.availability', ['token' => $token, 'domain' => 'shop.megzkids.com', 'check' => 'dns', 'for' => 'megzkids']))
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('subdomain', 'megzkids.'.$base)
            ->assertJsonPath('records.0.type', 'CNAME')
            ->assertJsonPath('records.0.found', true);

        $this->getJson(route('central.register.availability', ['token' => $token, 'domain' => 'shop.'.$base]))
            ->assertJsonPath('available', false);
    });

    it('refuses an unknown or closed registration and a missing query', function (): void {
        [, $token] = completionRegistration(['status' => RegistrationStatus::Completed]);

        $this->getJson(route('central.register.availability', ['token' => Str::random(48), 'slug' => 'megzkids']))->assertForbidden();
        $this->getJson(route('central.register.availability', ['token' => $token, 'slug' => 'megzkids']))->assertForbidden();
        $this->getJson(route('central.register.availability', ['token' => $token]))->assertUnprocessable();
    });
});
