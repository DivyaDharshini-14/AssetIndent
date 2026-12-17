<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_assignments', function (Blueprint $table) {
            if (! Schema::hasColumn('asset_assignments', 'to_department_id')) {
                $table->foreignId('to_department_id')
                    ->nullable()
                    ->after('to_location')
                    ->constrained('departments')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('asset_assignments', function (Blueprint $table) {
            if (Schema::hasColumn('asset_assignments', 'to_department_id')) {
                $table->dropConstrainedForeignId('to_department_id');
            }
        });
    }
};
