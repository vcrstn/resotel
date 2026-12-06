<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Seed the initial Resotel administrator account using environment credentials.
     */
    public function run(): void
    {
        $email = strtolower(trim((string) config('resotel.admin.email', 'admin@resotel.hotel')));
        $name = trim((string) config('resotel.admin.name', 'Admin User'));
        $password = (string) config('resotel.admin.password', '');

        if ($password === '') {
            throw new RuntimeException(
                'RESOTEL_ADMIN_PASSWORD must be set in backend/.env before running AdminUserSeeder.'
            );
        }

        User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name !== '' ? $name : 'Admin User',
                'password' => $password,
                'role' => UserRole::ADMIN,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );
    }
}
