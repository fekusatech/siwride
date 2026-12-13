<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('rs_schedule_id')->nullable()->constrained('rs_schedules')->nullOnDelete();
            $table->index(['rs_schedule_id', 'date', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['rs_schedule_id', 'date', 'status']);
            $table->dropConstrainedForeignId('rs_schedule_id');
        });
    }
};
