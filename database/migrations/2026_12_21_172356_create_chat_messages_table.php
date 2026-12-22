<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $table->string('role', 10);
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->json('api_content')->nullable();
            $table->boolean('in_api_history')->default(true);
            $table->json('tool_calls')->nullable();
            $table->string('model', 50)->nullable();
            foreach (['input_tokens', 'cache_read_tokens', 'cache_write_tokens', 'output_tokens', 'latency_ms'] as $column) {
                $table->unsignedInteger($column)->nullable();
            }
            $table->decimal('cost_usd', 10, 6)->nullable();
            $table->string('stop_reason', 30)->nullable();
            $table->tinyInteger('rating')->nullable();
            $table->foreignId('flagged_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('flag_note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
    }
};
