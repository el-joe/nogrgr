<?php

namespace App\Modules\Identity\Console;

use App\Modules\Identity\DTOs\AdminData;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Enums\SystemRole;
use App\Modules\Identity\Exceptions\AdminRuleException;
use App\Modules\Identity\Http\Requests\Admin\AdminRequest;
use App\Modules\Identity\Services\AdminService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * First platform admin of a fresh server (docs/plan/deploy.md, first deploy): asks the
 * name, email and password (hidden, typed twice, the admin form's password rule), syncs
 * the central permissions + super-admin role, creates the account as an active
 * super-admin. Refuses an email that is already an admin. The password is never printed.
 *
 *   php artisan admin:create
 *   ADMIN_PASSWORD='…' php artisan admin:create --no-interaction --name="Ops" --email=ops@example.com
 *
 * Without a terminal the password comes from --password or, better (kept out of the
 * shell history and process list), the ADMIN_PASSWORD environment variable.
 */
class CreateAdminCommand extends Command
{
    public const PASSWORD_ENV = 'ADMIN_PASSWORD';

    protected $signature = 'admin:create
        {--name= : Full name}
        {--email= : Login email}
        {--password= : Password (prefer the ADMIN_PASSWORD environment variable)}';

    protected $description = 'Create a platform super-admin (first admin of a fresh server)';

    public function handle(AdminService $admins): int
    {
        $interactive = $this->input->isInteractive();
        $name = trim((string) ($this->option('name') ?: ($interactive ? $this->ask('Name') : '')));
        $email = strtolower(trim((string) ($this->option('email') ?: ($interactive ? $this->ask('Email') : ''))));
        [$password, $confirmation] = $this->password($interactive);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'string', 'email:rfc', 'max:191'],
                'password' => ['required', 'string', 'max:191', 'confirmed', AdminRequest::passwordRule()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        try {
            $admin = $admins->createSuperAdmin(new AdminData($name, $email, SystemRole::SuperAdmin->value, AccountStatus::Active, $password));
        } catch (AdminRuleException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Super-admin {$admin->email} created (id {$admin->id}). Sign in at ".route('admin.login'));

        return self::SUCCESS;
    }

    /**
     * Password + confirmation: asked hidden twice on a terminal; otherwise --password or
     * the ADMIN_PASSWORD environment variable (confirmed by itself).
     *
     * @return array{0: string, 1: string}
     */
    private function password(bool $interactive): array
    {
        $given = $this->option('password');
        $given = is_string($given) && $given !== '' ? $given : getenv(self::PASSWORD_ENV);

        if (is_string($given) && $given !== '') {
            return [$given, $given];
        }

        if (! $interactive) {
            return ['', ''];
        }

        return [(string) $this->secret('Password (12+ characters with letters, numbers and symbols)'), (string) $this->secret('Confirm password')];
    }
}
