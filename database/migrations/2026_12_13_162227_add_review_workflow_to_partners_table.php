<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->unsignedInteger('application_version')->default(1);
            $table->timestamp('submitted_at')->nullable();
            $table->json('requested_changes')->nullable();
        });
        DB::table('partners')->where('type', 'travel')->whereNotNull('partner_account_id')->update(['submitted_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn(['application_version', 'submitted_at', 'requested_changes']);
        });
    }
};
