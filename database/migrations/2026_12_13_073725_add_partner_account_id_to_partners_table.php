<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->foreignId('partner_account_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_account_id');
        });
        // Existing applications may have no legacy password; retain nullable compatibility.
    }
};
