<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoUserSeeder extends Seeder
{
    /**
     * Shared password for local/demo staff testing accounts only.
     * Never deploy or execute this seeder in production.
     */
    public const DEMO_PASSWORD = 'ResotelDemo2026!';

    /**
     * Environments permitted to seed local demo accounts.
     *
     * @var list<string>
     */
    public const ALLOWED_ENVIRONMENTS = ['local', 'testing'];

    /**
     * Canonical demo accounts for Resotel's three staff roles.
     *
     * @return list<array{name: string, email: string, role: UserRole}>
     */
    public static function accounts(): array
    {
        return [
            [
                'name' => 'Demo Administrator',
                'email' => 'admin@resotel.test',
                'role' => UserRole::ADMIN,
            ],
            [
                'name' => 'Demo Manager',
                'email' => 'manager@resotel.test',
                'role' => UserRole::MANAGER,
            ],
            [
                'name' => 'Demo Front Desk',
                'email' => 'frontdesk@resotel.test',
                'role' => UserRole::FRONT_DESK,
            ],
        ];
    }

    /**
     * Seed exactly the three local/demo staff accounts idempotently.
     */
    public function run(): void
    {
        $this->guardEnvironment();

        // Ensure the three system roles and their RBAC permission mappings exist.
        app(RolePermissionSeeder::class)->run();

        foreach (self::accounts() as $account) {
            $email = strtolower(trim($account['email']));

            /** @var User|null $existing */
            $existing = User::query()
                ->where('email', $email)
                ->first();

            if (! $existing) {
                User::query()->create([
                    'name' => $account['name'],
                    'email' => $email,
                    'password' => self::DEMO_PASSWORD,
                    'role' => $account['role'],
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]);

                continue;
            }

            $updates = [
                'name' => $account['name'],
                'role' => $account['role'],
                'is_active' => true,
            ];

            if ($existing->email_verified_at === null) {
                $updates['email_verified_at'] = now();
            }

            if (! Hash::check(self::DEMO_PASSWORD, (string) $existing->password)) {
                $updates['password'] = self::DEMO_PASSWORD;
            }

            $existing->fill($updates);

            if ($existing->isDirty()) {
                $existing->save();
                $existing->flushPermissionCache();
            }
        }
    }

    private function guardEnvironment(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(
                'DemoUserSeeder cannot run in the production environment.'
            );
        }

        if (! app()->environment(self::ALLOWED_ENVIRONMENTS)) {
            $currentEnvironment = (string) app()->environment();

            throw new RuntimeException(
                "DemoUserSeeder may only run in local or testing environments (current: {$currentEnvironment})."
            );
        }
    }
}
