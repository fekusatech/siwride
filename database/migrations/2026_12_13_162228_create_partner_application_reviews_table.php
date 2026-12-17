<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_application_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('application_version');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('partner_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('from_status', 50)->nullable();
            $table->string('to_status', 50);
            $table->text('reason')->nullable();
            $table->json('requested_changes')->nullable();
            $table->json('changed_fields')->nullable();
            $table->string('notification_status', 20)->nullable();
            $table->unsignedInteger('notification_attempts')->default(0);
            $table->timestamp('notified_at')->nullable();
            $table->string('notification_error')->nullable();
            $table->timestamps();
            $table->index(['partner_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_application_reviews');
    }
};
