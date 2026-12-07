<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('role', 'super_admin')->exists()) {
            return;
        }
        $password = config('iqub.admin.password') ?: Str::password(14, symbols: false);
        User::create([
            'name' => 'Super Admin',
            'username' => config('iqub.admin.username'),
            'role' => 'super_admin',
            'password' => $password,
            'must_change_password' => true,
        ]);
        $this->command->warn('Super admin: '.config('iqub.admin.username')."  temporary password: {$password}");
    }
}
