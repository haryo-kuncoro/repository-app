<?php

namespace App\Commands;

use App\Libraries\VirusScanner;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Diagnosa deteksi ClamAV: menampilkan langkah demi langkah apa yang ditemukan dan mengapa
 * ClamAV terdeteksi / tidak terdeteksi. Sama dengan tombol "Uji ClamAV" di menu Pengaturan.
 */
class ScanCheck extends BaseCommand
{
    protected $group       = 'Repository';
    protected $name        = 'repository:scan-check';
    protected $description = 'Diagnosa koneksi ClamAV (clamd / clamscan) dan uji deteksi EICAR.';
    protected $usage       = 'repository:scan-check';

    public function run(array $params)
    {
        $r = (new VirusScanner())->diagnose();

        $color = ['ok' => 'green', 'warn' => 'yellow', 'fail' => 'red', 'info' => 'white'];
        $mark  = ['ok' => '[ OK ]', 'warn' => '[WARN]', 'fail' => '[GAGAL]', 'info' => '[INFO]'];
        foreach ($r['checks'] as $c) {
            CLI::write($mark[$c['level']] . ' ' . $c['title'], $color[$c['level']]);
            if ($c['detail'] !== '') {
                foreach (explode("\n", $c['detail']) as $line) {
                    CLI::write('        ' . $line);
                }
            }
        }
        CLI::newLine();
        if ($r['reachable']) {
            CLI::write('Hasil: ClamAV TERDETEKSI via ' . $r['method'] . ($r['eicar'] === true ? ' dan lolos uji EICAR.' : '.'), 'green');
        } else {
            CLI::write('Hasil: ClamAV TIDAK terdeteksi.', 'red');
        }
        foreach ($r['hints'] as $i => $h) {
            CLI::write(($i + 1) . '. ' . $h, 'yellow');
        }

        return $r['reachable'] ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
