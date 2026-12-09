<?php

namespace App\Filters;

use App\Libraries\Upgrader;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Menjalankan pembaruan skema database otomatis pada request pertama setelah upload versi baru.
 * Request normal hanya memeriksa keberadaan satu berkas flag (tanpa query).
 */
class UpgradeFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (is_cli() || ! config(\Config\Repository::class)->autoMigrate) {
            return null;
        }
        if (Upgrader::isCurrentFast()) {
            return null;
        }

        $res = Upgrader::run();
        if (in_array($res['state'], ['current', 'upgraded', 'skipped'], true)) {
            return null;
        }

        // busy / failed: jangan biarkan aplikasi berjalan di atas skema setengah jadi.
        $busy = $res['state'] === 'busy';
        $html = '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
              . '<meta name="robots" content="noindex"><title>Pembaruan sistem</title>'
              . '<style>body{font-family:system-ui,sans-serif;background:#f3f6fb;color:#1e293b;display:grid;place-items:center;min-height:100vh;margin:0;padding:1.5rem}'
              . '.b{max-width:440px;background:#fff;border-radius:1rem;padding:2rem;box-shadow:0 10px 40px rgba(0,0,0,.12);text-align:center}'
              . 'p{color:#64748b;line-height:1.5}</style></head><body><div class="b"><h1 style="font-size:1.2rem">'
              . ($busy ? 'Sistem sedang diperbarui' : 'Pembaruan database gagal')
              . '</h1><p>' . ($busy ? 'Mohon tunggu beberapa detik lalu muat ulang halaman ini.' : 'Hubungi administrator. Detail teknis tercatat pada berkas log aplikasi (writable/logs). Admin dapat menonaktifkan pembaruan otomatis dengan <code>repository.autoMigrate = false</code> di .env lalu menjalankan <code>php spark migrate</code>.')
              . '</p></div></body></html>';

        return service('response')->setStatusCode(503)->setHeader('Retry-After', $busy ? '5' : '60')->setHeader('Cache-Control', 'no-store')->setBody($html);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
