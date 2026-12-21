<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('storage_inventory_path_ledger')
            || ! Schema::hasColumn('storage_inventory_path_ledger', 'state')) {
            throw new RuntimeException('The storage inventory ledger must exist before adding absence verification.');
        }

        $driver = DB::connection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE storage_inventory_path_ledger MODIFY state ENUM('reserved','referenced','orphan_pending','account_pending','deleted_verified','absence_verified','unknown') NOT NULL");
        } elseif ($driver !== 'sqlite') {
            throw new RuntimeException('Unsupported database driver for storage ledger state expansion.');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('storage_inventory_path_ledger')
            && DB::table('storage_inventory_path_ledger')->where('state', 'absence_verified')->exists()) {
            throw new RuntimeException('Cannot remove absence_verified while ledger records use it.');
        }

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE storage_inventory_path_ledger MODIFY state ENUM('reserved','referenced','orphan_pending','account_pending','deleted_verified','unknown') NOT NULL");
        }
    }
};
