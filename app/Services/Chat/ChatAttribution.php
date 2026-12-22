<?php

namespace App\Services\Chat;

use App\Models\ChatConversation;
use Illuminate\Support\Str;

class ChatAttribution
{
    public function resolve(mixed $id, mixed $signature, string $channel): ?string
    {
        if (! is_string($id) || ! Str::isUlid($id) || ! is_string($signature) || ! hash_equals(hash_hmac('sha256', $id, (string) config('app.key')), $signature)) {
            return null;
        }

        $conversation = ChatConversation::whereKey($id)->where('channel', $channel)->first();
        if ($conversation === null) {
            return null;
        }

        $cutoff = now()->subDay();
        foreach ($conversation->messages()->where('role', 'ai')->whereNotNull('meta->link_clicked_at')->get(['meta']) as $message) {
            $clickedAt = $message->meta['link_clicked_at'] ?? '';
            if ($clickedAt >= $cutoff->toIso8601String()) {
                return $id;
            }
        }

        return null;
    }
}
