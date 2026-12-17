<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approver_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('delegate_id')->constrained('users')->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->text('reason');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['approver_id', 'is_active', 'from_date', 'to_date'], 'idx_delegations_approver_dates');
            $table->index(['delegate_id', 'is_active', 'from_date', 'to_date'], 'idx_delegations_delegate_dates');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_delegations');
    }
};
