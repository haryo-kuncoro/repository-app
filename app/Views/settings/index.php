<?php
/**
 * @var array<string,array{0:string,1:string}> $groups
 * @var array<string,array<string,mixed>> $schema
 * @var array<string,string> $current
 * @var array<string,string> $stored
 * @var bool $hasSecret
 * @var array<string,mixed> $scanner
 * @var int|null $phpLimit
 */
$posted = session()->getFlashdata('old');
$errors = form_errors();
$value  = static function (string $key) use ($current, $posted) {
    return is_array($posted) && array_key_exists($key, $posted) ? $posted[$key] : $current[$key];
};
$firstErrorGroup = null;
foreach ($schema as $k => $def) { if (isset($errors[$k])) { $firstErrorGroup = $def['group']; break; } }
$activeTab = $firstErrorGroup ?? 'general';
?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('title') ?>Pengaturan<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('partials/page_head', ['title' => 'Pengaturan', 'subtitle' => 'Atur identitas website, sesi login, keamanan, unggahan, dan antivirus.']) ?>

<form method="post" action="<?= site_url('settings') ?>" id="settings-form" autocomplete="off" data-once>
<?= csrf_field() ?>
<div class="row g-3">
    <div class="col-lg-3">
        <div class="card"><div class="list-group list-group-flush rounded settings-tabs" role="tablist">
            <?php foreach ($groups as $gk => [$glabel, $gicon]): ?>
                <button type="button" class="list-group-item list-group-item-action d-flex align-items-center gap-2<?= $gk === $activeTab ? ' active' : '' ?>" data-bs-toggle="list" data-bs-target="#tab-<?= esc($gk, 'attr') ?>" role="tab">
                    <i class="bi <?= esc($gicon, 'attr') ?>"></i><?= esc($glabel) ?>
                    <?php if ($firstErrorGroup !== null && array_filter($errors, static fn ($e, $k) => ($schema[$k]['group'] ?? '') === $gk, ARRAY_FILTER_USE_BOTH) !== []): ?><span class="badge text-bg-danger ms-auto">!</span><?php endif; ?>
                </button>
            <?php endforeach; ?>
        </div></div>
    </div>

    <div class="col-lg-9">
        <div class="tab-content">
        <?php foreach ($groups as $gk => [$glabel, $gicon]): ?>
            <div class="tab-pane fade<?= $gk === $activeTab ? ' show active' : '' ?>" id="tab-<?= esc($gk, 'attr') ?>" role="tabpanel">
            <div class="card"><div class="card-header"><i class="bi <?= esc($gicon, 'attr') ?> me-2"></i><?= esc($glabel) ?></div><div class="card-body">

            <?php if ($gk === 'scan'): ?>
                <div class="alert alert-<?= $scanner['warning'] ? 'warning' : 'success' ?> d-flex gap-2 align-items-start" id="scan-status">
                    <i class="bi <?= $scanner['warning'] ? 'bi-exclamation-triangle' : 'bi-shield-check' ?> fs-5"></i>
                    <div><strong>Status saat ini:</strong> <?= esc($scanner['label']) ?><?= $scanner['warning'] ? '<div class="small">' . esc($scanner['warning']) . '</div>' : '' ?></div>
                </div>
            <?php endif; ?>

            <?php foreach ($schema as $key => $def): if ($def['group'] !== $gk) { continue; }
                $val = $value($key); $err = $errors[$key] ?? null; $inv = $err ? ' is-invalid' : ''; $id = 'f-' . $key; ?>
                <div class="mb-3">
                <?php if ($def['type'] === 'bool'): ?>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="<?= esc($id, 'attr') ?>" name="<?= esc($key, 'attr') ?>" value="1" <?= (string) $val === '1' ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="<?= esc($id, 'attr') ?>"><?= esc($def['label']) ?></label></div>
                <?php else: ?>
                    <label class="form-label" for="<?= esc($id, 'attr') ?>"><?= esc($def['label']) ?></label>
                    <?php if ($def['type'] === 'enum'): ?>
                        <select class="form-select<?= $inv ?>" id="<?= esc($id, 'attr') ?>" name="<?= esc($key, 'attr') ?>">
                            <?php foreach ($def['options'] as $ov => $ol): ?><option value="<?= esc($ov, 'attr') ?>" <?= (string) $val === (string) $ov ? 'selected' : '' ?>><?= esc($ol) ?></option><?php endforeach; ?>
                        </select>
                    <?php elseif ($def['type'] === 'int'): ?>
                        <input class="form-control<?= $inv ?>" type="number" id="<?= esc($id, 'attr') ?>" name="<?= esc($key, 'attr') ?>" min="<?= (int) $def['min'] ?>" max="<?= (int) $def['max'] ?>" value="<?= esc((string) $val, 'attr') ?>" required>
                    <?php elseif ($def['type'] === 'secret'): ?>
                        <input class="form-control<?= $inv ?>" type="password" id="<?= esc($id, 'attr') ?>" name="<?= esc($key, 'attr') ?>" maxlength="<?= (int) $def['max'] ?>" autocomplete="new-password" placeholder="<?= $hasSecret ? '•••••••• (tersimpan — kosongkan bila tidak diubah)' : 'belum diisi' ?>">
                    <?php elseif ($def['type'] === 'list'):
                        $sel = is_array($val) ? $val : ($val === '' ? [] : explode(',', (string) $val)); ?>
                        <div class="d-flex flex-wrap gap-3 <?= $inv ? 'is-invalid' : '' ?>">
                        <?php foreach ($def['options'] as $o): ?>
                            <div class="form-check"><input class="form-check-input" type="checkbox" id="<?= esc($id . '-' . $o, 'attr') ?>" name="<?= esc($key, 'attr') ?>[]" value="<?= esc($o, 'attr') ?>" <?= in_array($o, $sel, true) ? 'checked' : '' ?>><label class="form-check-label" for="<?= esc($id . '-' . $o, 'attr') ?>">.<?= esc($o) ?></label></div>
                        <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <input class="form-control<?= $inv ?>" type="text" id="<?= esc($id, 'attr') ?>" name="<?= esc($key, 'attr') ?>" maxlength="<?= (int) $def['max'] ?>" value="<?= esc((string) $val, 'attr') ?>" spellcheck="false">
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($err): ?><div class="invalid-feedback d-block"><?= esc($err) ?></div><?php endif; ?>
                <?php $hint = $def['hint'] ?? ''; if ($key === 'maxUploadKb' && $phpLimit !== null) { $hint .= ' Batas PHP server saat ini: ' . format_bytes($phpLimit * 1024) . '.'; } ?>
                <?php if ($hint !== ''): ?><div class="form-text"><?= esc(trim($hint)) ?></div><?php endif; ?>
                <?php if (isset($stored[$key])): ?><div class="form-text text-primary"><i class="bi bi-database me-1"></i>Nilai diatur dari halaman ini</div><?php endif; ?>
                </div>
            <?php endforeach; ?>

            <?php if ($gk === 'system'): ?>
                <hr>
                <div class="alert alert-<?= $upgrade['pending'] === [] ? 'success' : 'warning' ?> mb-3">
                    <?php if ($upgrade['pending'] === []): ?>
                        <i class="bi bi-check-circle me-1"></i>Skema database sudah <strong>terkini</strong> (<?= (int) $upgrade['applied'] ?> migrasi tercatat). Versi aplikasi <?= esc($cfgVersion) ?>.
                    <?php else: ?>
                        <i class="bi bi-exclamation-triangle me-1"></i><strong><?= count($upgrade['pending']) ?> migrasi belum dijalankan:</strong>
                        <ul class="mb-0 small"><?php foreach ($upgrade['pending'] as $p): ?><li><code><?= esc($p) ?></code></li><?php endforeach; ?></ul>
                    <?php endif; ?>
                </div>
                <button type="button" class="btn btn-outline-primary" data-post="<?= site_url('settings/upgrade') ?>" data-confirm-title="Jalankan pembaruan database?" data-confirm="Migrasi yang belum dijalankan akan diterapkan. Disarankan membuat backup terlebih dahulu." data-confirm-button="Ya, jalankan"><i class="bi bi-arrow-repeat me-1"></i>Periksa &amp; jalankan sekarang</button>
            <?php endif; ?>

            <?php if ($gk === 'scan'): ?>
                <hr>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <button type="button" class="btn btn-outline-primary" id="clamav-test" data-url="<?= site_url('settings/clamav-test') ?>"><i class="bi bi-activity me-1"></i>Uji ClamAV</button>
                    <span class="text-muted small">Menguji dengan nilai yang sedang diisi di atas (tanpa menyimpan), termasuk uji deteksi berkas EICAR.</span>
                </div>
                <div id="clamav-result" class="mt-3"></div>
            <?php endif; ?>
            </div></div>
            </div>
        <?php endforeach; ?>
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3">
            <button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i>Simpan Pengaturan</button>
            <button class="btn btn-outline-danger ms-auto" type="button" id="settings-reset" data-post="<?= site_url('settings/reset') ?>" data-confirm-title="Kembalikan ke bawaan?" data-confirm="Semua nilai yang diatur dari halaman ini akan dihapus dan aplikasi kembali memakai nilai bawaan / file .env." data-confirm-button="Ya, kembalikan"><i class="bi bi-arrow-counterclockwise me-1"></i>Kembalikan ke Bawaan</button>
        </div>
    </div>
</div>
</form>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?><script src="<?= asset_url('js/settings.js') ?>"></script><?= $this->endSection() ?>
