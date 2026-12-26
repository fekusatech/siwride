<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'conversation_id', 'request_hash', 'role', 'admin_id', 'body', 'api_content', 'in_api_history', 'tool_calls', 'model',
        'input_tokens', 'cache_read_tokens', 'cache_write_tokens', 'output_tokens', 'cost_usd', 'latency_ms',
        'stop_reason', 'rating', 'flagged_by_admin_id', 'flag_note', 'meta', 'created_at',
    ];

    protected $hidden = ['api_content', 'request_hash'];

    protected $attributes = ['in_api_history' => true];

    protected function casts(): array
    {
        return [
            'api_content' => 'array', 'tool_calls' => 'array', 'meta' => 'array', 'in_api_history' => 'boolean',
            'cost_usd' => 'decimal:6', 'rating' => 'integer',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
