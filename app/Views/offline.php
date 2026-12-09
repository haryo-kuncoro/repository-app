<?php $cfg = config('Repository'); ?>
<!DOCTYPE html>
<html lang="id" data-default-theme="<?= esc($cfg->defaultTheme, 'attr') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" href="favicon.ico" sizes="any">
    <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
    <title>Tidak ada koneksi · <?= esc($cfg->appName) ?></title>
    <style>
        :root { --bg:#f3f6fb; --card:#fff; --text:#1e293b; --muted:#64748b; --primary:#1f6feb; }
        @media (prefers-color-scheme: dark) { :root { --bg:#0b1220; --card:#111a2e; --text:#e2e8f0; --muted:#94a3b8; --primary:#3b82f6; } }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:grid; place-items:center; padding:1.5rem; background:var(--bg); color:var(--text); font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        .box { max-width:420px; text-align:center; background:var(--card); border-radius:1rem; padding:2.25rem 1.75rem; box-shadow:0 10px 40px rgba(0,0,0,.12); }
        .ico { width:64px; height:64px; border-radius:1rem; margin:0 auto 1rem; display:grid; place-items:center; font-size:2rem; background:linear-gradient(135deg,#14b8a6,#1f6feb); color:#fff; }
        h1 { font-size:1.25rem; margin:.25rem 0 .5rem; }
        p { color:var(--muted); line-height:1.5; margin:0 0 1.25rem; }
        a.btn { display:inline-block; background:var(--primary); color:#fff; text-decoration:none; padding:.6rem 1.25rem; border-radius:.6rem; font-weight:700; }
    </style>
</head>
<body>
    <div class="box">
        <div class="ico" aria-hidden="true">&#128268;</div>
        <h1>Tidak ada koneksi internet</h1>
        <p><?= esc($cfg->appName) ?> membutuhkan koneksi untuk menampilkan data dan berkas. Halaman &amp; berkas tidak disimpan offline demi keamanan. Periksa jaringan Anda lalu coba lagi.</p>
        <a class="btn" href="./">Coba lagi</a>
    </div>
</body>
</html>
