<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('asset_assignments') || ! Schema::hasColumn('asset_assignments', 'assigned_to')) {
            return;
        }

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $column = DB::selectOne("SHOW COLUMNS FROM `asset_assignments` LIKE 'assigned_to'");
        $type = strtolower((string) ($column->Type ?? ''));

        if (str_contains($type, "'department'")) {
            return;
        }

        DB::statement("ALTER TABLE `asset_assignments` MODIFY COLUMN `assigned_to` ENUM('employee', 'branch', 'department') NOT NULL DEFAULT 'branch'");
    }

    public function down(): void
    {
        if (! Schema::hasTable('asset_assignments') || ! Schema::hasColumn('asset_assignments', 'assigned_to')) {
            return;
        }

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $hasDepartmentRows = DB::table('asset_assignments')
            ->where('assigned_to', 'department')
            ->exists();

        if ($hasDepartmentRows) {
            return;
        }

        DB::statement("ALTER TABLE `asset_assignments` MODIFY COLUMN `assigned_to` ENUM('employee', 'branch') NOT NULL DEFAULT 'branch'");
    }
};
