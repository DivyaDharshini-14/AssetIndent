<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('indent_items', function (Blueprint $table) {
            $table->foreignId('item_master_id')->nullable()->constrained()->nullOnDelete();
        });

        // Include retired names in the ambiguity check, but never link a deleted item.
        DB::table('indent_items')->whereNull('item_master_id')->chunkById(500, function ($rows) {
            $matches = DB::table('indent_items as i')
                ->join('item_masters as m', function ($join) {
                    $join->whereRaw('LOWER(TRIM(i.item_name)) = LOWER(TRIM(m.item_name))')
                        ->whereRaw('(i.category_id IS NULL OR i.category_id = m.category_id)');
                })
                ->whereIn('i.id', $rows->pluck('id'))
                ->groupBy('i.id')->havingRaw('COUNT(*) = 1 AND COUNT(m.deleted_at) = 0')
                ->selectRaw('i.id, MIN(m.id) AS master_id')->get();

            foreach ($matches->groupBy('master_id') as $id => $group) {
                DB::table('indent_items')->whereIn('id', $group->pluck('id'))
                    ->whereNull('item_master_id')->update(['item_master_id' => $id]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('indent_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('item_master_id'));
    }
};
