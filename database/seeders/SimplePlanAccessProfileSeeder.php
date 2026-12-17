<?php

namespace Database\Seeders;

use App\Domain\Iam\Models\AccessProfile;
use App\Domain\Iam\Models\Application;
use App\Domain\Iam\Models\ApplicationRole;
use Illuminate\Database\Seeder;

class SimplePlanAccessProfileSeeder extends Seeder
{
    /**
     * Seed Role Bundles (Access Profiles) khusus untuk aplikasi Simple Plan.
     *
     * Catatan:
     * - Role `super-admin` tidak dibuatkan bundle baru, melainkan tetap dikaitkan
     *   ke bundle existing `super_admin` menggunakan syncWithoutDetaching().
     * - Role lainnya dibuatkan bundle tersendiri dengan slug snake_case mengikuti
     *   konvensi role bundle yang sudah ada (mis. `petugas_tik`, `sekretaris`, `tim_mutu`).
     */
    public function run(): void
    {
        $app = Application::where('app_key', 'simple-plan')->first();

        if (! $app) {
            $this->command->warn("⚠️ Application 'simple-plan' not found. Pastikan SimplePlanSeeder sudah dijalankan.");

            return;
        }

        $roles = ApplicationRole::where('application_id', $app->id)
            ->get()
            ->keyBy('slug');

        // 1. Kaitkan `simple-plan:super-admin` ke bundle existing `super_admin` (tanpa membuat bundle baru)
        $superAdminRole = $roles->get('super-admin');
        $superAdminProfile = AccessProfile::where('slug', 'super_admin')->first();

        if ($superAdminRole && $superAdminProfile) {
            $superAdminProfile->roles()->syncWithoutDetaching([$superAdminRole->id]);
            $this->command->info("  ✅ Role 'simple-plan:super-admin' dipastikan terhubung ke bundle existing 'super_admin'.");
        } elseif (! $superAdminRole) {
            $this->command->warn("⚠️ Role 'super-admin' untuk 'simple-plan' tidak ditemukan.");
        } else {
            $this->command->warn("⚠️ Bundle existing 'super_admin' tidak ditemukan, melewati pengaitan role 'super-admin'.");
        }

        // 2. Role Bundles tersendiri khusus Simple Plan (selain super-admin)
        $bundles = [
            [
                'slug' => 'koordinator_sarpras',
                'name' => 'Koordinator Sarpras',
                'description' => 'Akses profil Koordinator Sarana dan Prasarana pada Simple Plan untuk verifikasi, penugasan, penolakan, dan penanganan tiket helpdesk, pengelolaan penuh inventaris dan master aset, approval request desain, serta akses dan ekspor laporan operasional.',
                'role_slug' => 'koordinator-sarpras',
                'is_system' => false,
            ],
            [
                'slug' => 'petugas_tik',
                'name' => 'Petugas TIK',
                'description' => 'Akses profil Petugas Teknologi Informasi dan Komunikasi pada Simple Plan untuk menangani tiket helpdesk TIK, memperbarui data dan pemeliharaan inventaris aset TIK, mencetak label aset, serta mengelola request desain grafis.',
                'role_slug' => 'petugas-tik',
                'is_system' => false,
            ],
            [
                'slug' => 'petugas_sarpras',
                'name' => 'Petugas Sarpras',
                'description' => 'Akses profil Petugas Sarana dan Prasarana pada Simple Plan untuk menangani tiket helpdesk Sarpras, memperbarui data dan pemeliharaan inventaris aset Sarpras, mencetak label aset, serta menangani request desain.',
                'role_slug' => 'petugas-sarpras',
                'is_system' => false,
            ],
            [
                'slug' => 'manajemen',
                'name' => 'Manajemen',
                'description' => 'Akses profil Manajemen pada Simple Plan untuk memantau dan mengekspor laporan helpdesk, inventaris, dan pemeliharaan aset, melihat daftar aset, serta mengajukan tiket dan request desain.',
                'role_slug' => 'management',
                'is_system' => false,
            ],
            [
                'slug' => 'user_simple_plan',
                'name' => 'User Simple Plan',
                'description' => 'Akses profil pengguna umum (pemohon layanan) pada Simple Plan untuk membuat dan memantau tiket helpdesk, mengajukan request desain grafis, serta melihat informasi aset unit.',
                'role_slug' => 'user',
                'is_system' => false,
            ],
        ];

        foreach ($bundles as $bundle) {
            $role = $roles->get($bundle['role_slug']);

            if (! $role) {
                $this->command->warn("⚠️ Role '{$bundle['role_slug']}' tidak ditemukan untuk 'simple-plan'. Pastikan SimplePlanSeeder sudah dijalankan.");
                continue;
            }

            $profile = AccessProfile::updateOrCreate(
                ['slug' => $bundle['slug']],
                [
                    'name' => $bundle['name'],
                    'description' => $bundle['description'],
                    'is_system' => $bundle['is_system'],
                    'is_active' => true,
                ]
            );

            $profile->roles()->syncWithoutDetaching([$role->id]);

            $this->command->info("  ✅ Role Bundle '{$profile->slug}' ({$profile->name}) berhasil di-seed & dikaitkan ke role '{$role->slug}'.");
        }

        $this->command->info("✅ Simple Plan Access Profiles (Role Bundles) seeding completed!");
    }
}
