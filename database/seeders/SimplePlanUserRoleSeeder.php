<?php

namespace Database\Seeders;

use App\Domain\Iam\Models\AccessProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SimplePlanUserRoleSeeder extends Seeder
{
    /**
     * Mapping role Simple Plan (dari users.xlsx / simple_plan_users.csv)
     * ke slug Role Bundle (AccessProfile) di IAM Server.
     *
     * @var array<string, string>
     */
    private const ROLE_TO_BUNDLE_SLUG = [
        'super-admin' => 'super_admin',
        'koordinator-sarpras' => 'koordinator_sarpras',
        'petugas-tik' => 'petugas_tik',
        'petugas-sarpras' => 'petugas_sarpras',
        'management' => 'manajemen',
        'user' => 'user_simple_plan',
    ];

    /**
     * Bundle yang eksklusif milik Simple Plan (selain super_admin),
     * dipakai agar pergantian role Simple Plan tidak menyisakan bundle lama Simple Plan
     * sambil tetap mempertahankan bundle aplikasi lain (siimut, ikp, rbv, dll.).
     *
     * @var list<string>
     */
    private const SIMPLE_PLAN_EXCLUSIVE_BUNDLES = [
        'koordinator_sarpras',
        'petugas_tik',
        'petugas_sarpras',
        'manajemen',
        'user_simple_plan',
    ];

    public function run(): void
    {
        $csvFile = database_path('simple_plan_users.csv');

        if (! file_exists($csvFile)) {
            $this->command->warn("⚠️ File data tidak ditemukan: {$csvFile}");

            return;
        }

        $profiles = AccessProfile::whereIn('slug', array_values(self::ROLE_TO_BUNDLE_SLUG))
            ->get()
            ->keyBy('slug');

        $missingBundles = array_diff(array_values(self::ROLE_TO_BUNDLE_SLUG), $profiles->keys()->all());
        if (! empty($missingBundles)) {
            $this->command->warn(
                '⚠️ Beberapa Role Bundle belum tersedia: ' . implode(', ', $missingBundles) .
                '. Pastikan SimplePlanAccessProfileSeeder sudah dijalankan.'
            );
        }

        $exclusiveBundleIds = $profiles
            ->only(self::SIMPLE_PLAN_EXCLUSIVE_BUNDLES)
            ->pluck('id')
            ->all();

        $handle = fopen($csvFile, 'r');
        if ($handle === false) {
            $this->command->warn("⚠️ Gagal membuka file CSV: {$csvFile}");

            return;
        }

        $header = fgetcsv($handle);
        if (! is_array($header)) {
            fclose($handle);
            $this->command->warn('⚠️ Header CSV kosong atau tidak valid.');

            return;
        }

        $header = array_map(static fn ($col): string => trim((string) $col), $header);
        $nameIdx = array_search('Nama', $header, true);
        $roleIdx = array_search('Role', $header, true);
        $nipIdx = array_search('NIP', $header, true);
        $passwordIdx = array_search('Password', $header, true);

        if ($nameIdx === false || $roleIdx === false || $nipIdx === false) {
            fclose($handle);
            $this->command->warn('⚠️ Kolom wajib (Nama, Role, NIP) tidak ditemukan di header CSV.');

            return;
        }

        $matchedExisting = 0;
        $createdUsers = 0;
        $assignedRoles = 0;
        $skippedRows = 0;

        while (($row = fgetcsv($handle)) !== false) {
            $nip = trim((string) ($row[$nipIdx] ?? ''));
            $name = trim((string) ($row[$nameIdx] ?? ''));
            $roleSlug = strtolower(trim((string) ($row[$roleIdx] ?? '')));
            $password = $passwordIdx !== false ? trim((string) ($row[$passwordIdx] ?? '')) : '';

            if ($nip === '' || $name === '' || $roleSlug === '') {
                $skippedRows++;
                continue;
            }

            $bundleSlug = self::ROLE_TO_BUNDLE_SLUG[$roleSlug] ?? null;
            if (! $bundleSlug) {
                $this->command->warn("⚠️ Role '{$roleSlug}' untuk NIP {$nip} ({$name}) tidak dikenali, melewati.");
                $skippedRows++;
                continue;
            }

            $profile = $profiles->get($bundleSlug);
            if (! $profile) {
                $this->command->warn("⚠️ Role Bundle '{$bundleSlug}' belum ada untuk NIP {$nip} ({$name}), melewati.");
                $skippedRows++;
                continue;
            }

            // Cari berdasarkan NIP; hanya create jika belum ada di tabel users
            $user = User::where('nip', $nip)->first();

            if (! $user) {
                $user = User::create([
                    'nip' => $nip,
                    'name' => $name,
                    'email' => null,
                    'password' => Hash::make($password !== '' ? $password : 'rsch1234'),
                    'status' => 'active',
                ]);
                $createdUsers++;
            } else {
                $matchedExisting++;
            }

            // Lepas bundle khusus Simple Plan lain (jika ada) tanpa menyentuh bundle aplikasi lain
            $otherSimplePlanIds = array_values(array_diff($exclusiveBundleIds, [$profile->id]));
            if (! empty($otherSimplePlanIds)) {
                $user->accessProfiles()->detach($otherSimplePlanIds);
            }

            // Pasang bundle sesuai role di users.xlsx
            $user->accessProfiles()->syncWithoutDetaching([$profile->id]);
            $assignedRoles++;
        }

        fclose($handle);

        $this->command->newLine();
        $this->command->info('✅ SimplePlanUserRoleSeeder selesai!');
        $this->command->info("   User existing ditemukan (by NIP) : {$matchedExisting}");
        $this->command->info("   User baru dibuat                 : {$createdUsers}");
        $this->command->info("   Total role bundle di-assign      : {$assignedRoles}");
        $this->command->info("   Baris dilewati                   : {$skippedRows}");
    }
}
