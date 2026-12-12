<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('contact_name')->nullable();
            $table->text('business_address')->nullable();
            $table->string('operating_city')->nullable();
            $table->string('nib', 13)->nullable();
            $table->string('npwp', 16)->nullable();
            $table->string('nib_document')->nullable();
            $table->string('npwp_document')->nullable();
            $table->text('rejection_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn(['contact_name', 'business_address', 'operating_city', 'nib', 'npwp', 'nib_document', 'npwp_document', 'rejection_reason']);
        });
    }
};
