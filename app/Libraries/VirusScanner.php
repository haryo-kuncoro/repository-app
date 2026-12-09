<?php

namespace App\Libraries;

use Config\Repository;

/**
 * Orkestrator pemindaian setiap unggahan.
 *
 * Lapis 1: HeuristicScanner (murni PHP, selalu tersedia).
 * Lapis 2: ClamAV bila tersedia — lewat daemon clamd (socket Unix / TCP, murni PHP,
 *          cepat & hemat memori) atau biner clamscan (lambat; memuat DB tiap pindai).
 *
 * Mode (Config\Repository::$scanMode): auto | clamav | builtin | off.
 */
class VirusScanner
{
    /** Lokasi socket clamd yang umum (Debian/Ubuntu, RHEL/CentOS, Alpine, panel hosting). Dicoba langsung. */
    private const SOCKET_CANDIDATES = [
        '/var/run/clamav/clamd.ctl', '/run/clamav/clamd.ctl', '/var/run/clamav/clamd.sock', '/run/clamav/clamd.sock',
        '/var/run/clamd.scan/clamd.sock', '/run/clamd.scan/clamd.sock', '/var/run/clamd/clamd.sock', '/var/run/clamd.sock',
        '/tmp/clamd.sock', '/tmp/clamd.socket', '/tmp/clamd',
        '/www/server/clamav/clamd.sock', '/www/server/clamav/clamav/clamd.sock', '/usr/local/clamav/clamd.sock', '/opt/clamav/clamd.sock',
    ];
    /** Berkas konfigurasi clamd yang dibaca (bila diizinkan open_basedir) untuk menemukan socket/port. */
    private const CONF_CANDIDATES = [
        '/etc/clamav/clamd.conf', '/etc/clamd.conf', '/etc/clamd.d/scan.conf', '/etc/clamd.d/clamd.conf',
        '/usr/local/etc/clamd.conf', '/usr/local/etc/clamav/clamd.conf', '/www/server/clamav/etc/clamd.conf',
        '/www/server/clamav/clamd.conf', '/usr/local/clamav/etc/clamd.conf', '/opt/clamav/etc/clamd.conf',
    ];
    private const BINARY_CANDIDATES = [
        '/usr/bin/clamscan', '/usr/local/bin/clamscan', '/usr/sbin/clamscan', '/bin/clamscan', '/opt/clamav/bin/clamscan',
        '/usr/local/clamav/bin/clamscan', '/www/server/clamav/bin/clamscan', '/www/server/clamav/clamav/bin/clamscan',
    ];

    private Repository $cfg;
    private ?array $clamInfo = null;

    public function __construct(?Repository $cfg = null)
    {
        $this->cfg = $cfg ?? config(Repository::class);
    }

    /**
     * Pindai satu berkas.
     *
     * @return array{ok: bool, status: string, engine: string, signature: ?string, message: string, engine_down: bool}
     *   status: clean | infected | blocked | unscanned
     *   engine_down: true bila hasil karena mesin tidak dapat dipakai (bukan vonis atas berkas)
     */
    public function scan(string $path, string $ext): array
    {
        $mode = strtolower($this->cfg->scanMode);

        if ($mode === 'off') {
            return $this->result(true, 'unscanned', 'Tanpa pemindaian', null, 'Pemindaian dinonaktifkan.');
        }

        $h = (new HeuristicScanner($this->cfg))->scan($path, $ext);
        if ($h !== null) {
            return $this->result(
                false,
                'blocked',
                'Heuristik',
                $h['signature'],
                'Berkas ditolak oleh pemindai keamanan: ' . $h['detail'] . ' (' . $h['signature'] . ').'
            );
        }

        $engine = 'Heuristik';
        if (in_array($mode, ['auto', 'clamav'], true)) {
            $c = $this->clamScan($path);

            if ($c['state'] === 'infected') {
                return $this->result(
                    false,
                    'infected',
                    'ClamAV (' . $c['method'] . ')',
                    $c['signature'],
                    'Berkas ditolak: terdeteksi virus/malware (' . $c['signature'] . ').'
                );
            }
            if ($c['state'] === 'clean') {
                $engine = 'ClamAV (' . $c['method'] . ') + Heuristik';
            } elseif ($c['state'] === 'error') {
                // Antivirus ada tetapi gagal memeriksa (mis. melebihi batas ukuran): gagal tertutup.
                log_message('error', 'ClamAV gagal memindai: ' . $c['detail']);

                return $this->result(false, 'blocked', 'ClamAV (' . $c['method'] . ')', null, 'Pemindai antivirus gagal memeriksa berkas ini, unggahan ditolak demi keamanan.', true);
            } elseif ($mode === 'clamav') {
                return $this->result(false, 'blocked', 'ClamAV tidak tersedia', null, 'Pemindai antivirus (ClamAV) tidak tersedia, unggahan ditolak demi keamanan. Hubungi administrator.', true);
            }
            // mode auto + ClamAV tidak tersedia: lanjut dengan heuristik saja.
        }

        return $this->result(true, 'clean', $engine, null, 'Bersih.');
    }

    /**
     * Ringkasan mesin yang aktif (untuk ditampilkan ke pengguna/admin).
     *
     * @return array{label: string, clam: bool, mode: string, warning: ?string}
     */
    public function describe(): array
    {
        $mode = strtolower($this->cfg->scanMode);
        if ($mode === 'off') {
            return ['label' => 'Pemindaian virus dinonaktifkan', 'clam' => false, 'mode' => $mode, 'warning' => 'Unggahan tidak dipindai.'];
        }
        if ($mode === 'builtin') {
            return ['label' => 'Pemindai heuristik bawaan', 'clam' => false, 'mode' => $mode, 'warning' => null];
        }

        $info = $this->detectClam();
        if ($info['available']) {
            return ['label' => 'ClamAV (' . $info['method'] . ') + pemindai heuristik', 'clam' => true, 'mode' => $mode, 'warning' => null];
        }
        if ($mode === 'clamav') {
            return ['label' => 'ClamAV tidak tersedia', 'clam' => false, 'mode' => $mode, 'warning' => 'ClamAV wajib tetapi tidak terdeteksi: semua unggahan akan ditolak.'];
        }

        return ['label' => 'Pemindai heuristik bawaan', 'clam' => false, 'mode' => $mode, 'warning' => 'ClamAV tidak terdeteksi di server ini; hanya pemindaian heuristik yang berjalan.'];
    }

    // ------------------------------------------------------------------
    // ClamAV
    // ------------------------------------------------------------------

    /** @return array{available: bool, method: ?string} */
    private function detectClam(): array
    {
        if ($this->clamInfo !== null) {
            return $this->clamInfo;
        }

        foreach ($this->clamdTargets() as [$address, $label]) {
            [$fp] = $this->connect($address);
            if ($fp === null) {
                continue;
            }
            $pong = $this->command($fp, 'PING');
            fclose($fp);
            if ($pong === 'PONG') {
                return $this->clamInfo = ['available' => true, 'method' => $label];
            }
        }
        if ($this->binary() !== null) {
            return $this->clamInfo = ['available' => true, 'method' => 'clamscan'];
        }

        return $this->clamInfo = ['available' => false, 'method' => null];
    }

    /**
     * @return array{state: string, method: ?string, signature: ?string, detail: string}
     *   state: clean | infected | error | unavailable
     */
    private function clamScan(string $path): array
    {
        foreach ($this->clamdTargets() as [$address, $label]) {
            [$fp] = $this->connect($address);
            if ($fp !== null) {
                $r = $this->clamdInstream($fp, $path);
                fclose($fp);

                return $r + ['method' => $label];
            }
        }

        $bin = $this->binary();
        if ($bin !== null) {
            return $this->clamscanBinary($bin, $path) + ['method' => 'clamscan'];
        }

        return ['state' => 'unavailable', 'method' => null, 'signature' => null, 'detail' => 'ClamAV tidak ditemukan'];
    }

    /**
     * Daftar tujuan clamd berurutan: pengaturan eksplisit lebih dulu, lalu hasil baca clamd.conf,
     * lokasi umum, dan TCP 127.0.0.1:3310. Tidak memakai file_exists() — di hosting dengan
     * open_basedir (aaPanel, dll.) file_exists() selalu false untuk path di luar situs, padahal
     * koneksi socket/TCP tetap bisa dilakukan.
     *
     * @return list<array{0: string, 1: string}> [alamat, label]
     */
    private function clamdTargets(?array $override = null): array
    {
        $socket = $override['clamdSocket'] ?? $this->cfg->clamdSocket;
        $host   = $override['clamdHost'] ?? $this->cfg->clamdHost;
        $port   = (int) ($override['clamdPort'] ?? $this->cfg->clamdPort);

        $targets = [];
        $add     = static function (string $addr, string $label) use (&$targets): void {
            foreach ($targets as [$a]) {
                if ($a === $addr) {
                    return;
                }
            }
            $targets[] = [$addr, $label];
        };

        if ($socket !== '') {
            $add('unix://' . $socket, 'clamd-socket');
        }
        if ($host !== '') {
            $add('tcp://' . $host . ':' . $port, 'clamd-tcp');
        }
        foreach ($this->discoverFromConf() as [$addr, $label]) {
            $add($addr, $label);
        }
        foreach (self::SOCKET_CANDIDATES as $candidate) {
            $add('unix://' . $candidate, 'clamd-socket');
        }
        $add('tcp://127.0.0.1:' . ($host === '' && $port > 0 ? $port : 3310), 'clamd-tcp');
        if ($port !== 3310 && $host === '') {
            $add('tcp://127.0.0.1:3310', 'clamd-tcp');
        }

        return $targets;
    }

    /** Baca clamd.conf (jika boleh) untuk LocalSocket / TCPSocket+TCPAddr. @return list<array{0:string,1:string}> */
    private function discoverFromConf(): array
    {
        $out = [];
        $files = self::CONF_CANDIDATES;
        foreach ((array) @glob('/etc/clamd.d/*.conf') as $g) {
            $files[] = $g;
        }
        foreach (array_unique($files) as $conf) {
            $txt = @is_readable($conf) ? @file_get_contents($conf) : false;
            if ($txt === false) {
                continue;
            }
            if (preg_match('/^\s*LocalSocket\s+(\S+)/m', $txt, $m) === 1 && str_starts_with($m[1], '/')) {
                $out[] = ['unix://' . $m[1], 'clamd-socket'];
            }
            if (preg_match('/^\s*TCPSocket\s+(\d{1,5})/m', $txt, $m) === 1) {
                $addr = preg_match('/^\s*TCPAddr\s+([A-Za-z0-9.\-:]+)/m', $txt, $a) === 1 && $a[1] !== 'any' && $a[1] !== '0.0.0.0' ? $a[1] : '127.0.0.1';
                $out[] = ['tcp://' . $addr . ':' . $m[1], 'clamd-tcp'];
            }
        }

        return $out;
    }

    /**
     * @return array{0: resource|null, 1: string} [koneksi, pesan error]
     */
    private function connect(string $address, int $timeout = 2): array
    {
        $errno = 0;
        $errstr = '';
        $fp    = @stream_socket_client($address, $errno, $errstr, $timeout);
        if ($fp === false) {
            $err = trim($errstr) !== '' ? trim($errstr) : (error_get_last()['message'] ?? 'gagal terhubung');

            return [null, $err];
        }
        stream_set_timeout($fp, max(5, $this->cfg->scanTimeout));

        return [$fp, ''];
    }

    /** Kirim perintah clamd bernama (PING, VERSION, ...) dan baca balasannya. @param resource $fp */
    private function command($fp, string $cmd): string
    {
        @fwrite($fp, 'z' . $cmd . "\0");

        return trim((string) @stream_get_contents($fp), "\0 \r\n");
    }

    /**
     * Protokol clamd INSTREAM: berkas dialirkan ke daemon, tidak perlu izin baca di sisi clamd.
     *
     * @param resource $fp
     *
     * @return array{state: string, signature: ?string, detail: string}
     */
    private function clamdInstream($fp, string $path): array
    {
        $h = @fopen($path, 'rb');
        if ($h === false) {
            return ['state' => 'error', 'signature' => null, 'detail' => 'berkas tidak dapat dibaca'];
        }

        $broken = @fwrite($fp, "zINSTREAM\0") === false;
        while (! $broken && ! feof($h)) {
            $chunk = fread($h, 65536);
            if ($chunk === false || $chunk === '') {
                break;
            }
            if (@fwrite($fp, pack('N', strlen($chunk)) . $chunk) === false) {
                $broken = true; // clamd menutup koneksi (mis. melebihi StreamMaxLength); baca balasannya
            }
        }
        fclose($h);
        if (! $broken) {
            @fwrite($fp, pack('N', 0));
        }

        $reply = trim((string) stream_get_contents($fp), "\0 \r\n");

        if (preg_match('/^stream: (.+) FOUND$/', $reply, $m) === 1) {
            return ['state' => 'infected', 'signature' => $m[1], 'detail' => $reply];
        }
        if ($reply === 'stream: OK') {
            return ['state' => 'clean', 'signature' => null, 'detail' => $reply];
        }

        return ['state' => 'error', 'signature' => null, 'detail' => $reply !== '' ? $reply : 'tidak ada balasan dari clamd'];
    }

    private function binary(?string $explicit = null): ?string
    {
        if (! $this->procOpenAllowed()) {
            return null;
        }

        $explicit ??= $this->cfg->clamscanPath;
        $candidates = $explicit !== '' ? [$explicit] : self::BINARY_CANDIDATES;
        if ($explicit === '') {
            foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
                if ($dir !== '' && str_starts_with($dir, '/')) {
                    $candidates[] = rtrim($dir, '/') . '/clamscan';
                }
            }
        }
        $flag = rtrim(WRITEPATH, '/\\') . '/cache/clamscan-nodb.flag';
        if (@is_file($flag) && time() - (int) @filemtime($flag) < 600) {
            return null; // baru saja diketahui tidak punya database virus
        }
        foreach (array_unique($candidates) as $bin) {
            if (@is_executable($bin)) {
                return $bin;
            }
        }

        return null;
    }

    private function procOpenAllowed(): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return ! in_array('proc_open', $disabled, true);
    }

    /** @return array{state: string, signature: ?string, detail: string} */
    private function clamscanBinary(string $bin, string $path): array
    {
        $cmd = [$bin, '--no-summary', '--stdout'];
        if ($this->cfg->clamDatabaseDir !== '') {
            $cmd[] = '--database=' . $this->cfg->clamDatabaseDir;
        }
        $cmd[] = '--';
        $cmd[] = $path;

        $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            return ['state' => 'error', 'signature' => null, 'detail' => 'clamscan tidak dapat dijalankan'];
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out      = '';
        $deadline = time() + max(5, $this->cfg->scanTimeout);

        while (true) {
            $out .= (string) stream_get_contents($pipes[1]);
            $status = proc_get_status($proc);
            if (! $status['running']) {
                $out .= (string) stream_get_contents($pipes[1]);
                $exit = $status['exitcode'];
                break;
            }
            if (time() > $deadline) {
                proc_terminate($proc, 9);
                $exit = -2;
                break;
            }
            usleep(50000);
        }
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        if ($exit === 0) {
            return ['state' => 'clean', 'signature' => null, 'detail' => trim($out)];
        }
        if ($exit === 1 && preg_match('/: (.+) FOUND\s*$/m', $out, $m) === 1) {
            return ['state' => 'infected', 'signature' => $m[1], 'detail' => trim($out)];
        }

        $detail = $exit === -2 ? 'waktu pemindaian habis' : trim($out . ' ' . $err);
        if (preg_match('/No supported database files found|cli_loaddbdir|Can.t open file or directory/i', $detail) === 1) {
            // ClamAV terpasang tetapi database virus belum diunduh (freshclam belum dijalankan): anggap tidak tersedia,
            // bukan "gagal memeriksa berkas" — agar mode otomatis tetap memakai pemindai heuristik. Mode "clamav" tetap menolak.
            @touch(rtrim(WRITEPATH, '/\\') . '/cache/clamscan-nodb.flag');
            log_message('error', 'clamscan tidak punya database virus (jalankan freshclam): ' . $detail);

            return ['state' => 'unavailable', 'signature' => null, 'detail' => $detail];
        }

        return ['state' => 'error', 'signature' => null, 'detail' => $detail];
    }

    // ------------------------------------------------------------------
    // Diagnosa (menu Pengaturan > Antivirus > Uji ClamAV, dan php spark repository:scan-check)
    // ------------------------------------------------------------------

    /** Berkas uji EICAR (disusun dari potongan agar berkas sumber ini tidak ditandai antivirus). */
    private static function eicar(): string
    {
        return 'X5O!P%@AP[4\\PZX54(P^)7CC)7}$' . 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!' . '$H+H*';
    }

    /**
     * Periksa langkah demi langkah mengapa ClamAV terdeteksi / tidak terdeteksi.
     *
     * @param array<string,mixed> $override nilai dari form (clamdSocket, clamdHost, clamdPort, clamscanPath)
     *
     * @return array{checks: list<array{level:string,title:string,detail:string}>, hints: list<string>, reachable: bool, method: ?string, version: ?string, eicar: ?bool}
     */
    public function diagnose(array $override = []): array
    {
        $checks = [];
        $hints  = [];
        $add    = static function (string $level, string $title, string $detail = '') use (&$checks): void {
            $checks[] = ['level' => $level, 'title' => $title, 'detail' => $detail];
        };

        // 1) Lingkungan PHP
        $basedir  = trim((string) ini_get('open_basedir'));
        $disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));
        $user     = function_exists('posix_geteuid') && function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : get_current_user();
        $add('info', 'PHP ' . PHP_VERSION . ' (' . PHP_SAPI . ')', 'Berjalan sebagai pengguna: ' . $user);
        $add($basedir !== '' ? 'warn' : 'ok', 'open_basedir', $basedir !== '' ? 'Aktif: ' . $basedir . ' — PHP tidak boleh memeriksa berkas di luar folder ini (mis. /usr/bin/clamscan). Koneksi socket/TCP ke clamd tetap diizinkan.' : 'Tidak dibatasi.');
        $needed  = array_values(array_intersect(['proc_open', 'stream_socket_client'], $disabled));
        $procOk  = $this->procOpenAllowed();
        $add($needed === [] ? 'ok' : 'warn', 'Fungsi PHP yang dibutuhkan', $needed === [] ? 'proc_open dan stream_socket_client tersedia.' : 'Dinonaktifkan di disable_functions: ' . implode(', ', $needed));
        if (! function_exists('stream_socket_client')) {
            $hints[] = 'Fungsi stream_socket_client dinonaktifkan di PHP sehingga clamd tidak dapat dihubungi. Hapus dari disable_functions (aaPanel: App Store → PHP → Settings → Disable functions), lalu restart PHP.';
        }

        // 2) clamd (socket / TCP)
        $reachable = false;
        $method    = null;
        $version   = null;
        $eicar     = null;
        $errors    = [];
        $seen      = 0;
        foreach ($this->clamdTargets($override) as [$address, $label]) {
            $seen++;
            [$fp, $err] = $this->connect($address, 2);
            if ($fp === null) {
                $errors[$address] = $err;

                continue;
            }
            $pong = $this->command($fp, 'PING');
            fclose($fp);
            if ($pong !== 'PONG') {
                $add('fail', 'clamd di ' . $address . ' terhubung tetapi tidak membalas PING', 'Balasan: ' . ($pong !== '' ? $pong : '(kosong)'));

                continue;
            }
            $reachable = true;
            $method  ??= $label;
            [$fp2] = $this->connect($address, 2);
            $ver = $fp2 ? $this->command($fp2, 'VERSION') : '';
            $fp2 && fclose($fp2);
            $version ??= $ver !== '' ? $ver : null;
            $add('ok', 'clamd aktif: ' . $address, $ver !== '' ? $ver : 'PING → PONG');

            // Uji end-to-end: kirim EICAR lewat INSTREAM
            [$fp3] = $this->connect($address, 2);
            if ($fp3 !== null) {
                $r = $this->instreamString($fp3, self::eicar());
                fclose($fp3);
                if ($r['state'] === 'infected') {
                    $eicar = true;
                    $add('ok', 'Uji deteksi EICAR berhasil', 'clamd mendeteksi: ' . $r['signature']);
                } elseif ($r['state'] === 'clean') {
                    $eicar = false;
                    $add('fail', 'clamd TIDAK mendeteksi berkas uji EICAR', 'Database signature kemungkinan kosong / belum diunduh.');
                    $hints[] = 'clamd aktif tetapi tidak mengenali EICAR: database virus belum diunduh atau rusak. Jalankan `freshclam` (aaPanel: terminal) lalu restart clamd.';
                } else {
                    $add('fail', 'Uji INSTREAM gagal', $r['detail']);
                    if (stripos($r['detail'], 'size limit') !== false) {
                        $hints[] = 'Batas StreamMaxLength di clamd.conf terlalu kecil. Set minimal sebesar ukuran unggahan maksimum (mis. `StreamMaxLength 100M`) dan restart clamd.';
                    }
                }
            }
            break; // cukup satu clamd yang berfungsi
        }
        if (! $reachable) {
            $lines = [];
            foreach (array_slice($errors, 0, 12, true) as $addr => $err) {
                $lines[] = $addr . ' → ' . $err;
            }
            $add('fail', 'clamd tidak dapat dihubungi (' . $seen . ' lokasi dicoba)', implode("\n", $lines));

            $perm = array_filter($errors, static fn ($e) => stripos($e, 'permission denied') !== false);
            if ($perm !== []) {
                $hints[] = 'Socket clamd ADA tetapi PHP tidak diizinkan memakainya (' . implode(', ', array_map(static fn ($a) => str_replace('unix://', '', $a), array_keys($perm))) . '). Di clamd.conf set `LocalSocketMode 666` (atau tambahkan user "' . $user . '" ke grup clamav), lalu restart clamd.';
            } else {
                $hints[] = 'clamd tampaknya TIDAK berjalan / tidak mendengarkan di lokasi umum. Cek di terminal: `ps aux | grep clamd`, `systemctl status clamav-daemon` (Debian/Ubuntu) atau `systemctl status clamd@scan` (CentOS/RHEL). clamd menolak start bila database virus belum ada — jalankan `freshclam` dulu.';
                $hints[] = 'Cara paling andal (tidak terpengaruh open_basedir / izin socket): aktifkan TCP lokal. Di clamd.conf tambahkan `TCPSocket 3310` dan `TCPAddr 127.0.0.1`, restart clamd, lalu isi Host clamd = 127.0.0.1 dan Port = 3310 di sini. Cari berkasnya: `find / -name "clamd*.conf" 2>/dev/null`.';
                $hints[] = 'Biarkan port 3310 hanya mendengarkan 127.0.0.1 (jangan 0.0.0.0) agar tidak terbuka ke internet.';
            }
        }

        // 3) clamscan (biner)
        @unlink(rtrim(WRITEPATH, '/\\') . '/cache/clamscan-nodb.flag');
        $bin = $this->binary($override['clamscanPath'] ?? null);
        if (! $procOk) {
            $add('warn', 'Biner clamscan tidak dapat dipakai', 'Fungsi proc_open dinonaktifkan di PHP (umum di aaPanel/cPanel). Gunakan clamd lewat socket/TCP.');
            if (! $reachable) {
                $hints[] = 'Alternatif: aktifkan proc_open (hapus dari disable_functions PHP) agar clamscan dapat dipanggil — tetapi clamd via TCP lebih cepat dan lebih aman.';
            }
        } elseif ($bin === null) {
            $add('warn', 'Biner clamscan tidak ditemukan', ($basedir !== '' ? 'open_basedir membuat PHP tidak bisa memeriksa /usr/bin dll. ' : '') . 'Lokasi yang dicoba: ' . implode(', ', array_slice(self::BINARY_CANDIDATES, 0, 4)) . ', dst. Isi "Path biner clamscan" bila ClamAV terpasang di tempat lain (cari: `which clamscan`).');
        } else {
            $out = '';
            $proc = @proc_open([$bin, '--version'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (is_resource($proc)) {
                $out = trim((string) stream_get_contents($pipes[1]));
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);
            }
            $add('ok', 'clamscan ditemukan: ' . $bin, $out !== '' ? $out : 'dapat dijalankan');
            $version ??= $out !== '' ? $out : null;
            if (! $reachable) {
                $tmp = rtrim(WRITEPATH, '/\\') . '/cache/eicar-' . bin2hex(random_bytes(4)) . '.txt';
                if (@file_put_contents($tmp, self::eicar()) !== false) {
                    $r = $this->clamscanBinary($bin, $tmp);
                    @unlink($tmp);
                    if ($r['state'] === 'infected') {
                        $reachable = true;
                        $method    = 'clamscan';
                        $eicar     = true;
                        $add('ok', 'Uji deteksi EICAR via clamscan berhasil', (string) $r['signature']);
                    } else {
                        $add('fail', 'clamscan gagal mendeteksi EICAR', $r['detail'] !== '' ? $r['detail'] : 'tidak ada keluaran');
                        $hints[] = 'clamscan ada tetapi tidak punya database virus (atau rusak). Jalankan `freshclam` (aaPanel: terminal) untuk mengunduhnya, lalu coba lagi.';
                    }
                }
            }
        }

        return ['checks' => $checks, 'hints' => array_values(array_unique($hints)), 'reachable' => $reachable, 'method' => $method, 'version' => $version, 'eicar' => $eicar];
    }

    /**
     * @param resource $fp
     *
     * @return array{state: string, signature: ?string, detail: string}
     */
    private function instreamString($fp, string $data): array
    {
        @fwrite($fp, "zINSTREAM\0");
        @fwrite($fp, pack('N', strlen($data)) . $data);
        @fwrite($fp, pack('N', 0));
        $reply = trim((string) @stream_get_contents($fp), "\0 \r\n");
        if (preg_match('/^stream: (.+) FOUND$/', $reply, $m) === 1) {
            return ['state' => 'infected', 'signature' => $m[1], 'detail' => $reply];
        }
        if ($reply === 'stream: OK') {
            return ['state' => 'clean', 'signature' => null, 'detail' => $reply];
        }

        return ['state' => 'error', 'signature' => null, 'detail' => $reply !== '' ? $reply : 'tidak ada balasan dari clamd'];
    }

    /** @return array{ok: bool, status: string, engine: string, signature: ?string, message: string, engine_down: bool} */
    private function result(bool $ok, string $status, string $engine, ?string $signature, string $message, bool $engineDown = false): array
    {
        return [
            'ok'          => $ok,
            'status'      => $status,
            'engine'      => $engine,
            'signature'   => $signature,
            'message'     => $message,
            'engine_down' => $engineDown,
        ];
    }
}
