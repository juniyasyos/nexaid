<?php

namespace Database\Seeders;

use App\Domain\Iam\Models\AccessProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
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
        $startedAt = microtime(true);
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

        $parsedRows = [];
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

            $parsedRows[$nip] = [
                'nip' => $nip,
                'name' => $name,
                'password' => $password !== '' ? $password : 'rsch1234',
                'profile_id' => $profile->id,
            ];
        }

        fclose($handle);

        if (empty($parsedRows)) {
            $this->command->warn('⚠️ Tidak ada data user valid untuk di-seed.');

            return;
        }

        $now = now();
        $allNips = array_keys($parsedRows);
        $passwordHashCache = [];

        $matchedExisting = 0;
        $createdUsers = 0;
        $assignedRoles = 0;

        // Jalankan dalam transaksi + bulk query langsung agar tidak memicu
        // UserObserver / UserAccessProfileObserver (HTTP sync sinkron per user).
        DB::transaction(function () use (
            $parsedRows,
            $allNips,
            $exclusiveBundleIds,
            $now,
            &$passwordHashCache,
            &$matchedExisting,
            &$createdUsers,
            &$assignedRoles
        ): void {
            // 1. Prefetch user existing berdasarkan NIP dalam 1 query
            $existingUserIdsByNip = User::whereIn('nip', $allNips)
                ->pluck('id', 'nip')
                ->all();

            // 2. Bulk insert hanya user yang NIP-nya belum ada
            $usersToInsert = [];
            $newNips = [];

            foreach ($parsedRows as $nip => $item) {
                if (isset($existingUserIdsByNip[$nip])) {
                    $matchedExisting++;
                    continue;
                }

                $rawPassword = $item['password'];
                if (! isset($passwordHashCache[$rawPassword])) {
                    $passwordHashCache[$rawPassword] = Hash::make($rawPassword);
                }

                $usersToInsert[] = [
                    'nip' => $nip,
                    'name' => $item['name'],
                    'email' => null,
                    'password' => $passwordHashCache[$rawPassword],
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $newNips[] = $nip;
            }

            if (! empty($usersToInsert)) {
                foreach (array_chunk($usersToInsert, 200) as $chunk) {
                    DB::table('users')->insert($chunk);
                }

                $createdUsers = count($usersToInsert);

                $createdUserIdsByNip = User::whereIn('nip', $newNips)
                    ->pluck('id', 'nip')
                    ->all();

                $existingUserIdsByNip = $existingUserIdsByNip + $createdUserIdsByNip;
            }

            // 3. Kelompokkan user berdasarkan target profile_id untuk bulk detach & bulk insert
            $userIdsByTargetProfile = [];
            $pivotRowsToInsert = [];

            foreach ($parsedRows as $nip => $item) {
                $userId = $existingUserIdsByNip[$nip] ?? null;
                if (! $userId) {
                    continue;
                }

                $targetProfileId = $item['profile_id'];
                $userIdsByTargetProfile[$targetProfileId][] = $userId;

                $pivotRowsToInsert[] = [
                    'user_id' => $userId,
                    'access_profile_id' => $targetProfileId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            // Lepas bundle eksklusif Simple Plan lain tanpa menyentuh bundle aplikasi lain
            if (! empty($exclusiveBundleIds)) {
                foreach ($userIdsByTargetProfile as $targetProfileId => $userIds) {
                    $otherSimplePlanIds = array_values(array_diff($exclusiveBundleIds, [$targetProfileId]));
                    if (empty($otherSimplePlanIds)) {
                        continue;
                    }

                    foreach (array_chunk($userIds, 500) as $userChunk) {
                        DB::table('user_access_profiles')
                            ->whereIn('user_id', $userChunk)
                            ->whereIn('access_profile_id', $otherSimplePlanIds)
                            ->delete();
                    }
                }
            }

            // Bulk insert pivot relasi user <-> access_profile (idempotent)
            if (! empty($pivotRowsToInsert)) {
                foreach (array_chunk($pivotRowsToInsert, 500) as $chunk) {
                    DB::table('user_access_profiles')->insertOrIgnore($chunk);
                }

                $assignedRoles = count($pivotRowsToInsert);
            }
        });

        $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);

        $this->command->newLine();
        $this->command->info("✅ SimplePlanUserRoleSeeder selesai dalam {$elapsedMs}ms!");
        $this->command->info("   User existing ditemukan (by NIP) : {$matchedExisting}");
        $this->command->info("   User baru dibuat                 : {$createdUsers}");
        $this->command->info("   Total role bundle di-assign      : {$assignedRoles}");
        $this->command->info("   Baris dilewati                   : {$skippedRows}");
        $this->command->info('   ℹ️ Jalankan 1x Sync Users dari panel IAM untuk push ke aplikasi client.');
    }
}
