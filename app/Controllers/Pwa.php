<?php

namespace App\Controllers;

use CodeIgniter\Controller;

/**
 * Manifest PWA dinamis (nama dari menu Pengaturan) dan halaman offline.
 * Keduanya publik (tanpa login) — hanya berisi nama aplikasi, tidak ada data internal.
 */
class Pwa extends Controller
{
    public function manifest()
    {
        $cfg = config(\Config\Repository::class);
        if (! $cfg->pwaEnabled) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $path = rtrim((string) (parse_url(base_url(), PHP_URL_PATH) ?: '/'), '/') . '/';
        $icon = static fn (string $f): string => $path . 'assets/icons/' . $f;

        $data = [
            'id'               => $path,
            'name'             => $cfg->appName,
            'short_name'       => mb_substr($cfg->appName, 0, 12),
            'description'      => $cfg->appTagline . ' — ' . $cfg->institution,
            'lang'             => 'id',
            'start_url'        => $path,
            'scope'            => $path,
            'display'          => 'standalone',
            'orientation'      => 'any',
            'background_color' => '#0f2a47',
            'theme_color'      => '#0f2a47',
            'categories'       => ['productivity', 'business'],
            'icons'            => [
                ['src' => $icon('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon('icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ];

        return $this->response
            ->setContentType('application/manifest+json', 'utf-8')
            ->setHeader('Cache-Control', 'public, max-age=300')
            ->setBody(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function offline()
    {
        return $this->response->setHeader('Cache-Control', 'public, max-age=300')->setBody(view('offline'));
    }
}
