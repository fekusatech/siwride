<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_provider_credentials', function (Blueprint $table) {
            $table->string('provider', 32)->primary();
            $table->text('encrypted_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_provider_credentials');
    }
};
