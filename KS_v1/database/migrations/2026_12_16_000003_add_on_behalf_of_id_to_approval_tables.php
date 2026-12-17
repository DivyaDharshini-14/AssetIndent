<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['approval_history', 'indent_approval_steps', 'po_approval_steps'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'on_behalf_of_id')) {
                    $table->foreignId('on_behalf_of_id')
                        ->nullable()
                        ->constrained('users')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['approval_history', 'indent_approval_steps', 'po_approval_steps'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'on_behalf_of_id')) {
                    $table->dropConstrainedForeignId('on_behalf_of_id');
                }
            });
        }
    }
};
