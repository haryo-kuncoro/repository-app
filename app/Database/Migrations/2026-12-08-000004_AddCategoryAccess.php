<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Akses per kategori: pengguna dapat dibatasi hanya ke kategori tertentu (lihat saja / kelola). */
class AddCategoryAccess extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('users', [
            'category_scope' => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'all', 'after' => 'role_id'],
        ]);

        $this->forge->addField([
            'user_id'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'category_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'level'       => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'view'],
        ]);
        $this->forge->addPrimaryKey(['user_id', 'category_id']);
        $this->forge->addKey('category_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('category_id', 'categories', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('user_category_access', true, ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci']);
    }

    public function down(): void
    {
        $this->forge->dropTable('user_category_access', true);
        $this->forge->dropColumn('users', 'category_scope');
    }
}
