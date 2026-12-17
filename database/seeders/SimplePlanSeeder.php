<?php

namespace Database\Seeders;

use App\Domain\Iam\Models\Application;
use App\Domain\Iam\Models\ApplicationRole;
use App\Domain\Iam\Models\UserApplicationRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class SimplePlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = User::where('nip', '0000.00000')->first();

        $host = env('HOST_IP') ?: (parse_url((string) config('app.url'), PHP_URL_HOST) ?: '127.0.0.1');
        $bePort = env('SIMPLE_PLAN_HOST_PORT', 7400);
        $fePort = env('FE_SIMPLE_PLAN_HOST_PORT', 7410);
        $beUrl = rtrim((string) env('SIMPLE_PLAN_URL', "http://{$host}:{$bePort}"), '/');
        $feUrl = rtrim((string) env('FE_SIMPLE_PLAN_URL', "http://{$host}:{$fePort}"), '/');

        $app = Application::updateOrCreate(
            ['app_key' => 'simple-plan'],
            [
                'name' => 'Simple Plan',
                'description' => 'Simple Plan - Helpdesk, Inventory & Design Management',
                'enabled' => true,
                'redirect_uris' => [
                    $feUrl,
                    $beUrl,
                ],
                'callback_url' => "{$beUrl}/api/v1/auth/sso/callback",
                'backchannel_url' => env('SIMPLE_PLAN_BACKCHANNEL_URL', 'http://web:7400'),
                'secret' => 'simple_plan_secret_key',
                'logo_url' => null,
                'token_expiry' => 3600,
                'created_by' => $admin?->id,
            ]
        );

        $this->command->info("App Client 'simple-plan' seeded/updated successfully!");

        $roles = [
            [
                'slug' => 'super-admin',
                'name' => 'Super Admin',
                'description' => 'Hak akses penuh sebagai Super Admin untuk Simple Plan',
                'is_system' => true,
            ],
            [
                'slug' => 'koordinator-sarpras',
                'name' => 'Koordinator Sarpras',
                'description' => 'Koordinator Sarana dan Prasarana',
                'is_system' => false,
            ],
            [
                'slug' => 'petugas-tik',
                'name' => 'Petugas TIK',
                'description' => 'Petugas Teknologi Informasi dan Komunikasi',
                'is_system' => false,
            ],
            [
                'slug' => 'petugas-sarpras',
                'name' => 'Petugas Sarpras',
                'description' => 'Petugas Sarana dan Prasarana',
                'is_system' => false,
            ],
            [
                'slug' => 'user',
                'name' => 'User',
                'description' => 'Pengguna umum / pemohon layanan',
                'is_system' => false,
            ],
            [
                'slug' => 'management',
                'name' => 'Manajemen',
                'description' => 'Akses laporan dan monitoring manajemen',
                'is_system' => false,
            ],
        ];

        foreach ($roles as $roleData) {
            ApplicationRole::firstOrCreate(
                [
                    'application_id' => $app->id,
                    'slug' => $roleData['slug'],
                ],
                [
                    'name' => $roleData['name'],
                    'description' => $roleData['description'],
                    'is_system' => $roleData['is_system'] ?? false,
                ]
            );
        }

        $this->command->info("Roles for 'simple-plan' seeded successfully!");

        if ($admin) {
            $superAdminRole = ApplicationRole::where('application_id', $app->id)
                ->where('slug', 'super-admin')
                ->first();

            if ($superAdminRole) {
                UserApplicationRole::firstOrCreate([
                    'user_id' => $admin->id,
                    'role_id' => $superAdminRole->id,
                    'application_id' => $app->id,
                ]);

                $this->command->info("Assigned 'super-admin' role for 'simple-plan' to user {$admin->nip} ({$admin->name}).");
            }
        } else {
            $this->command->warn("User with NIP '0000.00000' not found, skipping super-admin role assignment.");
        }
    }
}
