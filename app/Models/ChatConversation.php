<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ChatConversation extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'channel', 'visitor_token_hash', 'customer_id', 'status', 'assigned_admin_id', 'locale', 'last_page',
        'handover_reason', 'handover_summary', 'handover_at', 'contact_name', 'contact_email', 'contact_whatsapp',
        'ip_hash', 'user_agent', 'visitor_message_count', 'total_cost_usd', 'last_message_at', 'closed_at', 'meta',
    ];

    protected $hidden = ['visitor_token_hash', 'ip_hash', 'user_agent'];

    protected $attributes = ['status' => 'ai', 'visitor_message_count' => 0, 'total_cost_usd' => 0];

    protected function casts(): array
    {
        return [
            'handover_at' => 'datetime', 'last_message_at' => 'datetime', 'closed_at' => 'datetime',
            'meta' => 'array', 'visitor_message_count' => 'integer', 'total_cost_usd' => 'decimal:6',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class, 'conversation_id')->ofMany(['id' => 'max'], fn ($query) => $query->where('body', '!=', ''));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_id');
    }
}
