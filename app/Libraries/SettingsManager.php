<?php

namespace App\Libraries;

use Config\Repository;
use Throwable;

/**
 * Pengaturan aplikasi yang dapat diubah dari UI (tersimpan di tabel `settings`).
 *
 * Nilai tersimpan menimpa default kode / .env (hanya untuk kunci pada daftar putih SCHEMA).
 * Seluruh nilai divalidasi ketat — baik saat disimpan maupun saat dimuat — sehingga data
 * rusak di database tidak pernah merusak konfigurasi berjalan.
 */
class SettingsManager
{
    /** Ekstensi yang boleh diaktifkan (harus punya aturan MIME di Uploader). */
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'csv', 'zip', 'jpg', 'jpeg', 'png'];

    /**
     * group => label; field: type int|string|bool|enum|list|secret, plus min/max/options/hint.
     *
     * @var array<string, array<string,mixed>>
     */
    public const GROUPS = [
        'general'    => ['Umum', 'bi-window'],
        'appearance' => ['Tampilan & PWA', 'bi-palette'],
        'session'    => ['Sesi Login', 'bi-clock-history'],
        'security'   => ['Keamanan Login', 'bi-shield-lock'],
        'upload'     => ['Unggah Berkas', 'bi-cloud-arrow-up'],
        'scan'       => ['Antivirus', 'bi-bug'],
        'backup'     => ['Backup', 'bi-database-down'],
        'system'     => ['Pembaruan Database', 'bi-arrow-repeat'],
    ];

    /** @return array<string, array<string,mixed>> */
    public static function schema(): array
    {
        return [
            'appName'      => ['group' => 'general', 'type' => 'string', 'min' => 2, 'max' => 60, 'label' => 'Nama website', 'hint' => 'Tampil di sidebar, judul tab, halaman login, dan nama aplikasi PWA.'],
            'appTagline'   => ['group' => 'general', 'type' => 'string', 'min' => 0, 'max' => 40, 'label' => 'Subjudul', 'hint' => 'Teks kecil di bawah nama website pada sidebar.'],
            'institution'  => ['group' => 'general', 'type' => 'string', 'min' => 0, 'max' => 120, 'label' => 'Nama institusi', 'hint' => 'Tampil di halaman login, sidebar, dan footer.'],

            'defaultTheme' => ['group' => 'appearance', 'type' => 'enum', 'options' => ['auto' => 'Ikuti perangkat', 'light' => 'Terang', 'dark' => 'Gelap'], 'label' => 'Tema bawaan', 'hint' => 'Dipakai bila pengguna belum memilih tema sendiri lewat tombol di bilah atas.'],
            'pwaEnabled'   => ['group' => 'appearance', 'type' => 'bool', 'label' => 'Aktifkan PWA (dapat dipasang di layar utama)', 'hint' => 'Mendaftarkan service worker & manifest. Hanya aset statis yang disimpan offline; halaman dan data tidak pernah di-cache.'],

            'sessionIdleMinutes' => ['group' => 'session', 'type' => 'int', 'min' => 5, 'max' => 1440, 'label' => 'Batas tidak aktif (menit)', 'hint' => 'Pengguna otomatis keluar bila tidak ada aktivitas selama waktu ini.'],
            'sessionMaxHours'    => ['group' => 'session', 'type' => 'int', 'min' => 0, 'max' => 720, 'label' => 'Durasi sesi maksimum (jam)', 'hint' => 'Wajib login ulang setelah waktu ini sejak login, walau masih aktif. 0 = tanpa batas.'],

            'maxAttemptsPerAccount'    => ['group' => 'security', 'type' => 'int', 'min' => 1, 'max' => 50, 'label' => 'Maks. gagal login per akun + IP', 'hint' => 'Kombinasi username + IP yang sama.'],
            'maxAttemptsPerIdentifier' => ['group' => 'security', 'type' => 'int', 'min' => 1, 'max' => 200, 'label' => 'Maks. gagal login per akun (semua IP)', 'hint' => 'Melindungi dari serangan terdistribusi ke satu akun.'],
            'maxAttemptsPerIp'         => ['group' => 'security', 'type' => 'int', 'min' => 1, 'max' => 500, 'label' => 'Maks. percobaan gagal per IP', 'hint' => 'Login atau captcha gagal dari satu alamat IP.'],
            'lockMinutes'              => ['group' => 'security', 'type' => 'int', 'min' => 1, 'max' => 1440, 'label' => 'Lama penguncian (menit)', 'hint' => 'Sekaligus jendela waktu penghitungan percobaan gagal.'],
            'passwordMinLength'        => ['group' => 'security', 'type' => 'int', 'min' => 8, 'max' => 64, 'label' => 'Panjang minimal password', 'hint' => 'Berlaku untuk password baru; password lama tidak diubah.'],
            'captchaDriver'            => ['group' => 'security', 'type' => 'enum', 'options' => ['builtin' => 'Ceklis bawaan', 'recaptcha' => 'Google reCAPTCHA v2', 'turnstile' => 'Cloudflare Turnstile'], 'label' => 'Jenis captcha "Saya bukan robot"', 'hint' => 'reCAPTCHA / Turnstile membutuhkan site key & secret key. Salah isi kunci dapat mengunci semua orang dari login (lihat README cara memulihkan).'],
            'captchaSiteKey'           => ['group' => 'security', 'type' => 'string', 'min' => 0, 'max' => 200, 'pattern' => '/^[A-Za-z0-9_\-]*$/', 'label' => 'Site key captcha', 'hint' => 'Hanya untuk reCAPTCHA / Turnstile.'],
            'captchaSecretKey'         => ['group' => 'security', 'type' => 'secret', 'max' => 200, 'pattern' => '/^[A-Za-z0-9_\-]*$/', 'label' => 'Secret key captcha', 'hint' => 'Kosongkan untuk mempertahankan nilai tersimpan.'],
            'captchaMinSeconds'        => ['group' => 'security', 'type' => 'int', 'min' => 0, 'max' => 30, 'label' => 'Waktu minimal sebelum ceklis valid (detik)', 'hint' => 'Hanya untuk captcha bawaan.'],

            'maxUploadKb'       => ['group' => 'upload', 'type' => 'int', 'min' => 100, 'max' => 1048576, 'label' => 'Ukuran maksimum per berkas (KB)', 'hint' => 'Tidak boleh melebihi upload_max_filesize / post_max_size di PHP server Anda.'],
            'allowedExtensions' => ['group' => 'upload', 'type' => 'list', 'options' => self::EXTENSIONS, 'label' => 'Jenis berkas yang diizinkan', 'hint' => 'Isi berkas tetap diperiksa (MIME & magic bytes), bukan hanya ekstensi.'],

            'scanMode'     => ['group' => 'scan', 'type' => 'enum', 'options' => ['auto' => 'Otomatis (ClamAV bila ada + heuristik)', 'clamav' => 'ClamAV wajib (tolak unggahan bila ClamAV mati)', 'builtin' => 'Heuristik bawaan saja', 'off' => 'Nonaktif (tidak disarankan)'], 'label' => 'Mode pemindaian', 'hint' => ''],
            'clamdSocket'  => ['group' => 'scan', 'type' => 'string', 'min' => 0, 'max' => 200, 'pattern' => '#^(/[A-Za-z0-9._\-]+)*$#', 'label' => 'Path socket clamd', 'hint' => 'Kosong = deteksi otomatis. Contoh: /var/run/clamav/clamd.ctl'],
            'clamdHost'    => ['group' => 'scan', 'type' => 'string', 'min' => 0, 'max' => 120, 'pattern' => '/^[A-Za-z0-9.\-]*$/', 'label' => 'Host clamd (TCP)', 'hint' => 'Kosong = coba 127.0.0.1 otomatis. Contoh: 127.0.0.1 atau IP server ClamAV.'],
            'clamdPort'    => ['group' => 'scan', 'type' => 'int', 'min' => 1, 'max' => 65535, 'label' => 'Port clamd (TCP)', 'hint' => 'Bawaan 3310.'],
            'clamscanPath' => ['group' => 'scan', 'type' => 'string', 'min' => 0, 'max' => 200, 'pattern' => '#^(|(/[A-Za-z0-9._\-]+)*/clamscan)$#', 'label' => 'Path biner clamscan', 'hint' => 'Kosong = deteksi otomatis. Harus berakhiran /clamscan. Butuh fungsi proc_open aktif; lambat dibanding clamd.'],
            'scanTimeout'  => ['group' => 'scan', 'type' => 'int', 'min' => 5, 'max' => 600, 'label' => 'Batas waktu pemindaian (detik)', 'hint' => ''],
            'scanBlockMacros'            => ['group' => 'scan', 'type' => 'bool', 'label' => 'Tolak dokumen Office yang berisi makro', 'hint' => ''],
            'scanBlockActivePdf'         => ['group' => 'scan', 'type' => 'bool', 'label' => 'Tolak PDF berisi JavaScript / berkas tertanam', 'hint' => ''],
            'scanBlockEncryptedArchives' => ['group' => 'scan', 'type' => 'bool', 'label' => 'Tolak arsip ZIP terenkripsi', 'hint' => ''],

            'autoMigrate' => ['group' => 'system', 'type' => 'bool', 'label' => 'Migrasi database otomatis', 'hint' => 'Setelah Anda mengunggah versi baru, skema database diperbarui otomatis pada kunjungan pertama (tanpa php spark migrate). Disarankan tetap aktif; buat backup sebelum upgrade besar.'],
            'backupKeepAuto' => ['group' => 'backup', 'type' => 'int', 'min' => 1, 'max' => 365, 'label' => 'Jumlah backup otomatis yang disimpan', 'hint' => 'Untuk backup dari cron (php spark repository:backup --auto). Backup manual tidak pernah dihapus otomatis.'],
        ];
    }

    /** Nilai efektif saat ini sebagai string (untuk mengisi form). */
    public static function current(Repository $cfg): array
    {
        $out = [];
        foreach (self::schema() as $key => $def) {
            $v = $cfg->{$key};
            $out[$key] = match ($def['type']) {
                'bool'   => $v ? '1' : '0',
                'list'   => implode(',', (array) $v),
                'secret' => '',
                default  => (string) $v,
            };
        }

        return $out;
    }

    /**
     * Validasi satu nilai mentah. Mengembalikan [nilai string ternormalisasi|null, error|null].
     * Untuk tipe secret, string kosong berarti "tidak diubah" (null tanpa error).
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function check(string $key, mixed $raw): array
    {
        $def = self::schema()[$key] ?? null;
        if ($def === null) {
            return [null, 'Pengaturan tidak dikenal.'];
        }
        $label = $def['label'];

        switch ($def['type']) {
            case 'bool':
                return [$raw === '1' || $raw === 1 || $raw === true || $raw === 'on' ? '1' : '0', null];

            case 'int':
                if (! is_scalar($raw) || ! preg_match('/^\d{1,9}$/', trim((string) $raw))) {
                    return [null, "{$label}: harus berupa angka."];
                }
                $n = (int) $raw;
                if ($n < $def['min'] || $n > $def['max']) {
                    return [null, "{$label}: harus antara {$def['min']} dan {$def['max']}."];
                }

                return [(string) $n, null];

            case 'enum':
                if (! is_string($raw) || ! array_key_exists($raw, $def['options'])) {
                    return [null, "{$label}: pilihan tidak valid."];
                }

                return [$raw, null];

            case 'list':
                if (! is_array($raw)) {
                    return [null, "{$label}: pilih minimal satu."];
                }
                $items = array_values(array_unique(array_filter($raw, 'is_string')));
                if ($items === [] || array_diff($items, $def['options']) !== []) {
                    return [null, "{$label}: pilih minimal satu jenis yang valid."];
                }
                $items = array_values(array_intersect($def['options'], $items)); // urutan tetap

                return [implode(',', $items), null];

            case 'secret':
            case 'string':
                if (! is_string($raw)) {
                    return [null, "{$label}: nilai tidak valid."];
                }
                $s = trim($raw);
                if ($def['type'] === 'secret' && $s === '') {
                    return [null, null];
                }
                if (preg_match('/[\x00-\x1F\x7F]/', $s)) {
                    return [null, "{$label}: mengandung karakter yang tidak diizinkan."];
                }
                $len = mb_strlen($s);
                if ($len < ($def['min'] ?? 0) || $len > $def['max']) {
                    return [null, "{$label}: panjang " . ($def['min'] ?? 0) . "–{$def['max']} karakter."];
                }
                if (isset($def['pattern']) && preg_match($def['pattern'], $s) !== 1) {
                    return [null, "{$label}: format tidak valid."];
                }

                return [$s, null];
        }

        return [null, 'Tipe tidak dikenal.'];
    }

    /**
     * Validasi seluruh isian form.
     *
     * @param array<string,mixed> $input
     * @param array<string,string> $existing nilai tersimpan saat ini (untuk secret & validasi silang)
     *
     * @return array{values: array<string,string>, errors: array<string,string>}
     */
    public static function validate(array $input, array $existing = []): array
    {
        $values = [];
        $errors = [];
        foreach (self::schema() as $key => $def) {
            $raw = $input[$key] ?? ($def['type'] === 'bool' ? '0' : ($def['type'] === 'list' ? [] : ''));
            [$val, $err] = self::check($key, $raw);
            if ($err !== null) {
                $errors[$key] = $err;
            } elseif ($val !== null) {
                $values[$key] = $val;
            }
        }

        // Validasi silang
        $driver = $values['captchaDriver'] ?? 'builtin';
        if ($driver !== 'builtin' && ! isset($errors['captchaDriver'])) {
            $site   = $values['captchaSiteKey'] ?? '';
            $secret = $values['captchaSecretKey'] ?? ($existing['captchaSecretKey'] ?? '');
            if ($site === '' || $secret === '') {
                $errors['captchaDriver'] = 'Site key dan secret key wajib diisi untuk ' . self::schema()['captchaDriver']['options'][$driver] . '. Tanpa itu login akan terkunci.';
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /** @return array<string,string> semua nilai tersimpan di database (mentah). */
    public static function stored(): array
    {
        try {
            $db = \Config\Database::connect();
            if (! $db->tableExists('settings')) { // sebelum migrasi: tanpa error log berulang
                return [];
            }
            $rows = $db->table('settings')->select('k, v')->get();
            if ($rows === false) {
                return [];
            }

            return array_column($rows->getResultArray(), 'v', 'k');
        } catch (Throwable) {
            return [];
        }
    }

    /** Terapkan nilai tersimpan ke objek konfigurasi (dipanggil dari Config\Repository). */
    public static function applyTo(Repository $cfg): void
    {
        foreach (self::stored() as $key => $raw) {
            $def = self::schema()[$key] ?? null;
            if ($def === null || $raw === null) {
                continue;
            }
            $in = match ($def['type']) {
                'list'  => $raw === '' ? [] : explode(',', (string) $raw),
                default => $raw,
            };
            [$val, $err] = self::check($key, $in);
            if ($err !== null || $val === null) {
                continue; // nilai rusak diabaikan; default tetap berlaku
            }
            $cfg->{$key} = match ($def['type']) {
                'int'   => (int) $val,
                'bool'  => $val === '1',
                'list'  => explode(',', $val),
                default => $val,
            };
        }
    }

    /**
     * Simpan nilai (sudah tervalidasi).
     *
     * @param array<string,string> $values
     *
     * @return list<string> kunci yang nilainya berubah
     */
    public static function save(array $values, ?int $userId): array
    {
        $db      = \Config\Database::connect();
        $stored  = self::stored();
        $changed = [];
        $now     = date('Y-m-d H:i:s');
        foreach ($values as $key => $val) {
            if (! isset(self::schema()[$key])) {
                continue;
            }
            if (($stored[$key] ?? null) === $val) {
                continue;
            }
            $db->query('INSERT INTO settings (k, v, updated_by, updated_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)', [$key, $val, $userId, $now]);
            $changed[] = $key;
        }

        return $changed;
    }

    /** Hapus semua pengaturan tersimpan (kembali ke default kode / .env). */
    public static function reset(?string $key = null): int
    {
        $b = \Config\Database::connect()->table('settings');
        $key !== null ? $b->where('k', $key) : $b->where('k !=', '');
        $b->delete();

        return \Config\Database::connect()->affectedRows();
    }
}
