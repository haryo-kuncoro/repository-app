<?php

namespace App\Libraries;

use Config\Rbac;
use Throwable;

/**
 * Pembaruan skema database otomatis (pengganti `php spark migrate` setelah upload versi baru).
 *
 * Aman-by-design:
 *  - Hanya menjalankan migrasi yang SUDAH ADA di berkas aplikasi (kode tepercaya hasil upload) dan belum tercatat.
 *  - Hanya untuk instalasi yang sudah ada (tabel `migrations` & `users` ada); database kosong tidak disentuh.
 *  - Tidak pernah menjalankan seeder penuh (tidak membuat/mereset akun admin); hanya menyinkronkan katalog permission
 *    dan memberi Super Admin permission baru. Peran lain tidak diubah.
 *  - Satu proses saja (GET_LOCK) agar tidak terjadi migrasi ganda; kegagalan dicatat ke log tanpa membocorkan detail ke pengunjung.
 *  - Jalur cepat: satu berkas flag di writable/cache, tanpa query database pada request normal.
 */
class Upgrader
{
    private const LOCK = 'repository_upgrade';

    /** Tanda tangan keadaan "terkini": daftar migrasi + katalog permission + versi aplikasi. */
    public static function signature(): string
    {
        $files = glob(APPPATH . 'Database/Migrations/*.php') ?: [];
        $names = array_map('basename', $files);
        sort($names);
        $perms = array_keys(config(Rbac::class)->permissions);

        return substr(sha1(implode('|', $names) . '#' . implode(',', $perms) . '#' . config(\Config\Repository::class)->appVersion), 0, 16);
    }

    private static function flag(string $sig): string
    {
        return WRITEPATH . 'cache/upgrade-' . $sig . '.flag';
    }

    private static function failFlag(): string
    {
        return WRITEPATH . 'cache/upgrade-failed.flag';
    }

    public static function isCurrentFast(): bool
    {
        return is_file(self::flag(self::signature()));
    }

    /** Hapus flag agar pemeriksaan diulang pada request berikutnya (mis. setelah pemulihan backup). */
    public static function forget(): void
    {
        foreach (glob(WRITEPATH . 'cache/upgrade-*.flag') ?: [] as $f) {
            @unlink($f);
        }
    }

    /** @return array{installed:bool, pending:list<string>, applied:int} */
    public static function status(): array
    {
        $db = db_connect();
        try {
            if (! $db->tableExists('migrations') || ! $db->tableExists('users')) {
                return ['installed' => false, 'pending' => [], 'applied' => 0];
            }
            $done = array_column($db->table('migrations')->select('version')->get()->getResultArray(), 'version');
        } catch (Throwable $e) {
            return ['installed' => false, 'pending' => [], 'applied' => 0];
        }

        $pending = [];
        foreach (glob(APPPATH . 'Database/Migrations/*.php') ?: [] as $f) {
            $base = basename($f, '.php');
            if (preg_match('/^(\d{4}-\d{2}-\d{2}-\d{6})_(.+)$/', $base, $m)) {
                if (! in_array($m[1], $done, true)) {
                    $pending[] = $base;
                }
            }
        }
        sort($pending);

        return ['installed' => true, 'pending' => $pending, 'applied' => count($done)];
    }

    /**
     * @return array{state:string, migrated:list<string>, message?:string}
     *   state: current | upgraded | busy | failed | skipped
     */
    public static function run(bool $force = false): array
    {
        if (! $force && self::isCurrentFast()) {
            return ['state' => 'current', 'migrated' => []];
        }

        // Setelah gagal, jangan mencoba lagi tiap request (maks. sekali per 60 detik).
        $ff = self::failFlag();
        if (! $force && is_file($ff) && time() - (int) @filemtime($ff) < 60) {
            return ['state' => 'failed', 'migrated' => [], 'message' => 'Pembaruan database gagal sebelumnya.'];
        }

        $db = db_connect();
        try {
            $lock = $db->query('SELECT GET_LOCK(?, 0) AS l', [self::LOCK])->getRow();
            if (! $lock || (int) $lock->l !== 1) {
                return ['state' => 'busy', 'migrated' => []];
            }
        } catch (Throwable $e) {
            return ['state' => 'skipped', 'migrated' => []];
        }

        try {
            $st = self::status();
            if (! $st['installed']) {
                return ['state' => 'skipped', 'migrated' => []];
            }

            $ran = [];
            if ($st['pending'] !== []) {
                $migrations = \Config\Services::migrations();
                $migrations->setNamespace('App');
                if ($migrations->latest() === false) {
                    throw new \RuntimeException('Migrasi mengembalikan false.');
                }
                $ran = $st['pending'];
            }
            self::syncPermissions();

            @unlink($ff);
            self::forget();
            @file_put_contents(self::flag(self::signature()), (string) time(), LOCK_EX);

            if ($ran !== []) {
                log_message('notice', 'Repository: migrasi otomatis dijalankan: ' . implode(', ', $ran));
            }

            return ['state' => $ran !== [] ? 'upgraded' : 'current', 'migrated' => $ran];
        } catch (Throwable $e) {
            log_message('error', 'Repository: pembaruan database GAGAL: ' . $e->getMessage());
            @file_put_contents($ff, (string) time(), LOCK_EX);

            return ['state' => 'failed', 'migrated' => [], 'message' => $e->getMessage()];
        } finally {
            try {
                $db->query('SELECT RELEASE_LOCK(?)', [self::LOCK]);
            } catch (Throwable $e) {
            }
        }
    }

    /** Menambah permission baru ke katalog & memberikannya ke Super Admin. Tidak mengubah peran lain. */
    public static function syncPermissions(): void
    {
        $db = db_connect();
        if (! $db->tableExists('permissions') || ! $db->tableExists('roles') || ! $db->tableExists('role_permissions')) {
            return;
        }
        foreach (config(Rbac::class)->permissions as $key => [$label, $group]) {
            if ($db->table('permissions')->where('name', $key)->countAllResults() === 0) {
                $db->table('permissions')->insert(['name' => $key, 'label' => $label, 'group_name' => $group]);
            } else {
                $db->table('permissions')->where('name', $key)->update(['label' => $label, 'group_name' => $group]);
            }
        }
        $super = $db->table('roles')->where('slug', 'superadmin')->get()->getRowArray();
        if ($super === null) {
            return;
        }
        foreach ($db->table('permissions')->select('id')->get()->getResultArray() as $p) {
            $has = $db->table('role_permissions')->where(['role_id' => $super['id'], 'permission_id' => $p['id']])->countAllResults();
            if ($has === 0) {
                $db->table('role_permissions')->insert(['role_id' => $super['id'], 'permission_id' => $p['id']]);
            }
        }
    }
}
