<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_conversations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('channel', 10);
            $table->char('visitor_token_hash', 64)->index();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('ai')->index();
            $table->foreignId('assigned_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 5)->nullable();
            $table->string('last_page')->nullable();
            $table->string('handover_reason', 50)->nullable();
            $table->text('handover_summary')->nullable();
            $table->timestamp('handover_at')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_whatsapp')->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->string('user_agent')->nullable();
            $table->unsignedSmallInteger('visitor_message_count')->default(0);
            $table->decimal('total_cost_usd', 10, 6)->default(0);
            $table->timestamp('last_message_at')->index();
            $table->timestamp('closed_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['status', 'last_message_at']);
            $table->index(['visitor_token_hash', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_conversations');
    }
};
