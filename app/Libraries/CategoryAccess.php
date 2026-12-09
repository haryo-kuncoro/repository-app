<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseBuilder;

/**
 * Pembatasan akses berkas per kategori untuk SATU pengguna.
 *
 *  - scope "all"        : tidak ada pembatasan kategori (perilaku RBAC biasa).
 *  - scope "restricted" : hanya kategori yang terdaftar di user_category_access.
 *        level "view"   : melihat & mengunduh saja (berkas umum + miliknya).
 *        level "manage" : melihat semua berkas di kategori itu (termasuk "terbatas"),
 *                         serta mengunggah/mengubah/menghapus — selama peran pengguna
 *                         juga memiliki izin files.create / files.edit / files.delete.
 *
 * Super Admin selalu "all". Izin peran (verb) dan kategori (scope) saling melengkapi.
 */
class CategoryAccess
{
    public const VIEW   = 'view';
    public const MANAGE = 'manage';

    private bool $restricted;
    /** @var array<int,string> category_id => level */
    private array $levels = [];

    public function __construct(?array $user, bool $isSuperadmin)
    {
        $this->restricted = $user !== null && ! $isSuperadmin && ($user['category_scope'] ?? 'all') === 'restricted';
        if ($this->restricted) {
            $rows = db_connect()->table('user_category_access')->select('category_id, level')
                ->where('user_id', (int) $user['id'])->get()->getResultArray();
            foreach ($rows as $r) {
                $this->levels[(int) $r['category_id']] = $r['level'] === self::MANAGE ? self::MANAGE : self::VIEW;
            }
        }
    }

    public function restricted(): bool
    {
        return $this->restricted;
    }

    /** @return list<int> kategori yang boleh dilihat (view + manage). */
    public function viewIds(): array
    {
        return array_keys($this->levels);
    }

    /** @return list<int> */
    public function manageIds(): array
    {
        return array_keys(array_filter($this->levels, static fn ($l) => $l === self::MANAGE));
    }

    public function canViewCategory(int $categoryId): bool
    {
        return ! $this->restricted || isset($this->levels[$categoryId]);
    }

    public function canManageCategory(int $categoryId): bool
    {
        return ! $this->restricted || ($this->levels[$categoryId] ?? '') === self::MANAGE;
    }

    /** Bolehkah melihat berkas ini (kategori + visibilitas)? Hanya dipanggil untuk pengguna terbatas. */
    public function canViewFile(array $file, int $userId): bool
    {
        $level = $this->levels[(int) $file['category_id']] ?? null;
        if ($level === null) {
            return false;
        }

        return $level === self::MANAGE || $file['visibility'] === 'umum' || (int) $file['uploaded_by'] === $userId;
    }

    /**
     * Tambahkan batasan ke query berkas (alias tabel berkas = $alias). No-op bila tidak dibatasi.
     */
    public function restrict(BaseBuilder $b, int $userId, string $alias = 'f', bool $viewOnlyVisibility = true): void
    {
        if (! $this->restricted) {
            return;
        }
        $view   = $this->viewIds();
        $manage = $this->manageIds();
        if ($view === []) {
            $b->where('1 = 0', null, false);

            return;
        }

        $b->groupStart();
        if ($manage !== []) {
            $b->whereIn("{$alias}.category_id", $manage)->orGroupStart();
        } else {
            $b->groupStart();
        }
        $b->whereIn("{$alias}.category_id", $view);
        if ($viewOnlyVisibility) {
            $b->groupStart()->where("{$alias}.visibility", 'umum')->orWhere("{$alias}.uploaded_by", $userId)->groupEnd();
        }
        $b->groupEnd()->groupEnd();
    }
}
