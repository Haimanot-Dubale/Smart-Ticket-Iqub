<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class ResetAdmin extends Command
{
    protected $signature = 'admin:reset {password : New temporary password (at least 8 characters)}';

    protected $description = 'Set a new temporary password for the super admin';

    public function handle(): int
    {
        $password = (string) $this->argument('password');
        if (strlen($password) < 8) {
            $this->error('The password must have at least 8 characters.');

            return self::FAILURE;
        }
        $user = User::where('role', 'super_admin')->orderBy('id')->first();
        if (! $user) {
            $this->error('No super admin exists.');

            return self::FAILURE;
        }
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        $this->info("Password reset for {$user->username}. Log in and choose a new password.");

        return self::SUCCESS;
    }
}