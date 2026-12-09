<?php

namespace App\Commands;

use App\Libraries\SettingsManager;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Pemulihan lewat CLI bila pengaturan salah isi membuat Anda terkunci (mis. kunci captcha keliru).
 *   php spark repository:settings            -> tampilkan nilai yang disimpan
 *   php spark repository:settings reset      -> hapus SEMUA nilai (kembali ke default/.env)
 *   php spark repository:settings reset captchaDriver  -> hapus satu nilai
 */
class Settings extends BaseCommand
{
    protected $group       = 'Repository';
    protected $name        = 'repository:settings';
    protected $description = 'Lihat atau reset pengaturan aplikasi yang tersimpan di database.';
    protected $usage       = 'repository:settings [reset [kunci]]';

    public function run(array $params)
    {
        $action = $params[0] ?? 'list';

        if ($action === 'reset') {
            $key = $params[1] ?? null;
            if ($key !== null && ! isset(SettingsManager::schema()[$key])) {
                CLI::error('Kunci tidak dikenal: ' . $key);

                return EXIT_ERROR;
            }
            $n = SettingsManager::reset($key);
            CLI::write($n . ' nilai dihapus. Aplikasi kembali memakai nilai bawaan / .env.', 'green');

            return EXIT_SUCCESS;
        }

        $stored = SettingsManager::stored();
        if ($stored === []) {
            CLI::write('Belum ada pengaturan tersimpan (memakai nilai bawaan / .env).');

            return EXIT_SUCCESS;
        }
        $schema = SettingsManager::schema();
        foreach ($stored as $k => $v) {
            $secret = ($schema[$k]['type'] ?? '') === 'secret';
            CLI::write(str_pad($k, 28) . ($secret ? '********' : (is_array($v) ? implode(',', $v) : (string) $v)));
        }

        return EXIT_SUCCESS;
    }
}
