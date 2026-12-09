<?php

namespace App\Controllers;

use App\Libraries\SettingsManager;
use App\Libraries\VirusScanner;

/**
 * Halaman Pengaturan (hanya pengguna dengan izin settings.manage; Super Admin secara bawaan).
 * Nilai disimpan di tabel `settings`, divalidasi ketat, dan menimpa default kode / .env.
 */
class Settings extends BaseController
{
    public function index()
    {
        $cfg = config(\Config\Repository::class);

        return view('settings/index', [
            'groups'  => SettingsManager::GROUPS,
            'schema'  => SettingsManager::schema(),
            'current' => SettingsManager::current($cfg),
            'stored'  => SettingsManager::stored(),
            'hasSecret' => (SettingsManager::stored()['captchaSecretKey'] ?? '') !== '' || config(\Config\Repository::class)->captchaSecretKey !== '',
            'scanner' => (new VirusScanner($cfg))->describe(),
            'upgrade' => \App\Libraries\Upgrader::status(),
            'cfgVersion' => $cfg->appVersion,
            'phpLimit' => $this->phpUploadLimitKb(),
        ]);
    }

    public function upgrade()
    {
        $res = \App\Libraries\Upgrader::run(true);
        switch ($res['state']) {
            case 'upgraded':
                log_activity('db_upgrade', mb_substr('Migrasi database dijalankan: ' . implode(', ', $res['migrated']), 0, 255));

                return $this->flash('settings', 'success', count($res['migrated']) . ' migrasi berhasil dijalankan.');
            case 'current':
                return $this->flash('settings', 'info', 'Skema database sudah terkini.');
            case 'busy':
                return $this->flash('settings', 'warning', 'Pembaruan sedang berjalan di proses lain. Coba lagi sebentar.');
            default:
                log_activity('db_upgrade_failed', 'Pembaruan database gagal (lihat writable/logs)');

                return $this->flash('settings', 'error', 'Pembaruan database gagal. Lihat berkas log di writable/logs.');
        }
    }

    public function save()
    {
        $existing = SettingsManager::stored();
        $post     = $this->request->getPost();
        $res      = SettingsManager::validate(is_array($post) ? $post : [], $existing);

        if ($res['errors'] !== []) {
            // Jangan kembalikan secret ke form.
            unset($post['captchaSecretKey']);

            return redirect()->to(site_url('settings'))
                ->with('errors', $res['errors'])
                ->with('old', $post)
                ->with('error', 'Pengaturan belum disimpan: ' . count($res['errors']) . ' isian perlu diperbaiki.');
        }

        $before  = $existing;
        $changed = SettingsManager::save($res['values'], (int) $this->me()['id']);

        if ($changed === []) {
            return $this->flash('settings', 'info', 'Tidak ada perubahan.');
        }

        $parts = [];
        foreach ($changed as $key) {
            $secret  = (SettingsManager::schema()[$key]['type'] ?? '') === 'secret';
            $parts[] = $secret ? $key . ' (rahasia)' : $key . ': ' . mb_substr((string) ($before[$key] ?? '·'), 0, 40) . ' → ' . mb_substr($res['values'][$key], 0, 40);
        }
        log_activity('settings_update', mb_substr('Mengubah pengaturan — ' . implode('; ', $parts), 0, 255));
        if (($res['values']['scanMode'] ?? '') === 'off') {
            log_activity('settings_warning', 'Pemindaian virus DIMATIKAN lewat pengaturan');
        }

        $msg = count($changed) . ' pengaturan disimpan.';
        $limit = $this->phpUploadLimitKb();
        if ($limit !== null && (int) ($res['values']['maxUploadKb'] ?? 0) > $limit) {
            $msg .= ' Perhatian: batas unggah PHP server Anda hanya ' . format_bytes($limit * 1024) . ', unggahan lebih besar akan tetap ditolak server.';
        }

        return $this->flash('settings', 'success', $msg);
    }

    /** Kembalikan seluruh pengaturan ke default kode / .env. */
    public function reset()
    {
        $n = SettingsManager::reset();
        log_activity('settings_reset', 'Mengembalikan semua pengaturan ke bawaan (' . $n . ' nilai dihapus)');

        return $this->flash('settings', 'success', 'Semua pengaturan dikembalikan ke nilai bawaan (.env / default).');
    }

    /** Uji koneksi ClamAV dengan nilai yang sedang diisi di form (tanpa menyimpan). */
    public function clamavTest()
    {
        $override = [];
        foreach (['clamdSocket', 'clamdHost', 'clamdPort', 'clamscanPath'] as $key) {
            $raw = $this->request->getPost($key);
            if ($raw === null || $raw === '') {
                continue;
            }
            [$val, $err] = SettingsManager::check($key, $raw);
            if ($err !== null) {
                return $this->response->setJSON(['ok' => false, 'error' => $err]);
            }
            $override[$key] = $key === 'clamdPort' ? (int) $val : $val;
        }

        $r = (new VirusScanner())->diagnose($override);
        log_activity('settings_clamav_test', 'Uji ClamAV: ' . ($r['reachable'] ? 'terdeteksi via ' . $r['method'] : 'tidak terdeteksi'));

        return $this->response->setJSON(['ok' => true] + $r);
    }

    /** Batas unggah efektif PHP (KB) = min(upload_max_filesize, post_max_size); null bila tak terbatas. */
    private function phpUploadLimitKb(): ?int
    {
        $parse = static function (string $v): ?int {
            $v = trim($v);
            if ($v === '' || $v === '0' || $v === '-1') {
                return null;
            }
            $n = (float) $v;

            return (int) match (strtolower(substr($v, -1))) {
                'g' => $n * 1048576,
                'm' => $n * 1024,
                'k' => $n,
                default => $n / 1024,
            };
        };
        $a = $parse((string) ini_get('upload_max_filesize'));
        $b = $parse((string) ini_get('post_max_size'));

        return $a === null ? $b : ($b === null ? $a : min($a, $b));
    }
}
