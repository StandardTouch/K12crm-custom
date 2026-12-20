<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Makes sure the StandardTouch super admin exists. Runs on every deploy.
 * It does nothing unless SUPER_ADMIN_PASSWORD is set in the server's .env,
 * so no password is kept in the code. When the password changes in .env,
 * the next deploy sets the account to the new password.
 */
class EnsureSuperAdmin extends Command
{
    protected $signature = 'platform:ensure-super-admin';

    protected $description = 'Create or update the StandardTouch super admin from SUPER_ADMIN_PASSWORD';

    public function handle(): int
    {
        $password = (string) config('app.super_admin_password');
        if ($password === '') {
            $this->info('SUPER_ADMIN_PASSWORD is not set. Skipping.');

            return self::SUCCESS;
        }

        $email = (string) config('app.super_admin_email');
        $user = User::withoutGlobalScopes()->where('email', $email)->first();

        if (! $user) {
            User::create([
                'name' => 'Standard Touch Super Admin',
                'email' => $email,
                'password' => Hash::make($password),
                'is_super_admin' => true,
            ]);
            $this->info('Super admin created.');

            return self::SUCCESS;
        }

        $changes = ['is_super_admin' => true];
        if (! Hash::check($password, $user->password)) {
            $changes['password'] = Hash::make($password);
        }
        $user->forceFill($changes)->save();
        $this->info('Super admin is up to date.');

        return self::SUCCESS;
    }
}
