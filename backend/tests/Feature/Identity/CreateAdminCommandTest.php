<?php

use App\Modules\Identity\Models\Admin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/*
| `php artisan admin:create`: first super-admin of a fresh server — interactive (hidden,
| confirmed password) and --no-interaction for CI, the admin form's password rule,
| duplicate email refused, the password never printed.
*/

beforeEach(function (): void {
    $this->email = 'cmd-'.Str::lower(Str::random(8)).'@example.test';
    $this->password = 'Str0ng!Pass-'.Str::random(6);
});

it('creates an active super-admin without a terminal and never prints the password', function (): void {
    $this->artisan('admin:create', ['--no-interaction' => true, '--name' => 'Ops Admin', '--email' => strtoupper($this->email), '--password' => $this->password])
        ->expectsOutputToContain($this->email)
        ->doesntExpectOutputToContain($this->password)
        ->assertSuccessful();

    $admin = Admin::query()->where('email', $this->email)->sole();
    expect($admin->hasRole('super-admin'))->toBeTrue()
        ->and($admin->status->value)->toBe('active')
        ->and(Hash::check($this->password, (string) $admin->password))->toBeTrue()
        ->and($admin->can('localization.languages.manage'))->toBeTrue();
});

it('asks the name, email and a hidden confirmed password on a terminal', function (): void {
    $this->artisan('admin:create')
        ->expectsQuestion('Name', 'Ops Admin')
        ->expectsQuestion('Email', $this->email)
        ->expectsQuestion('Password (12+ characters with letters, numbers and symbols)', $this->password)
        ->expectsQuestion('Confirm password', $this->password)
        ->assertSuccessful();

    expect(Admin::query()->where('email', $this->email)->exists())->toBeTrue();
});

it('refuses a duplicate email, a weak or unconfirmed password and a missing password', function (): void {
    Admin::factory()->create(['email' => $this->email]);

    $this->artisan('admin:create', ['--no-interaction' => true, '--name' => 'Ops', '--email' => $this->email, '--password' => $this->password])
        ->expectsOutputToContain(__('identity::admins.rules.email_taken', ['email' => $this->email]))
        ->assertFailed();

    $other = 'other-'.$this->email;
    $this->artisan('admin:create', ['--no-interaction' => true, '--name' => 'Ops', '--email' => $other, '--password' => 'short'])->assertFailed();
    $this->artisan('admin:create', ['--no-interaction' => true, '--name' => 'Ops', '--email' => $other])->assertFailed();
    $this->artisan('admin:create')
        ->expectsQuestion('Name', 'Ops')
        ->expectsQuestion('Email', $other)
        ->expectsQuestion('Password (12+ characters with letters, numbers and symbols)', $this->password)
        ->expectsQuestion('Confirm password', $this->password.'x')
        ->assertFailed();

    expect(Admin::query()->where('email', $other)->exists())->toBeFalse()
        ->and(Admin::query()->where('email', $this->email)->count())->toBe(1);
});
