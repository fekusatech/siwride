<?php

namespace App\Services\Chat;

use Illuminate\Support\Facades\Http;

class GroqChatClient
{
    public function complete(string $key, string $model, array $system, array $history, array $tools = [], int $maxTokens = 1024): array
    {
        $messages = $system ? [['role' => 'system', 'content' => implode("\n\n", array_column($system, 'text'))]] : [];
        foreach ($history as $entry) {
            $text = [];
            $calls = [];
            foreach ((array) $entry['content'] as $block) {
                if (is_string($block)) {
                    $text[] = $block;
                } elseif ($block['type'] === 'text') {
                    $text[] = $block['text'];
                } elseif ($block['type'] === 'tool_use') {
                    $calls[] = ['id' => $block['id'], 'type' => 'function', 'function' => [
                        'name' => $block['name'], 'arguments' => json_encode((object) $block['input'], JSON_THROW_ON_ERROR),
                    ]];
                } elseif ($block['type'] === 'tool_result') {
                    $messages[] = ['role' => 'tool', 'tool_call_id' => $block['tool_use_id'], 'content' => $block['content']];
                }
            }
            if ($text || $calls) {
                $messages[] = [
                    'role' => $entry['role'],
                    'content' => implode("\n", $text),
                    ...($calls ? ['tool_calls' => $calls] : []),
                ];
            }
        }
        $payload = ['model' => $model, 'messages' => $messages, 'max_completion_tokens' => min($maxTokens, 1024), 'reasoning_effort' => 'low'];
        if ($tools) {
            $payload['tools'] = array_map(fn (array $tool): array => [
                'type' => 'function',
                'function' => ['name' => $tool['name'], 'description' => $tool['description'], 'parameters' => $tool['inputSchema']],
            ], $tools);
        }

        $json = Http::withToken($key)->acceptJson()->connectTimeout(5)->timeout(30)
            ->withoutRedirecting()->post('https://api.groq.com/openai/v1/chat/completions', $payload)->throw()->json();
        $choice = $json['choices'][0] ?? throw new \RuntimeException('Missing Groq completion.');
        $blocks = [];
        if (filled($choice['message']['content'] ?? null)) {
            $blocks[] = ['type' => 'text', 'text' => $choice['message']['content']];
        }
        foreach ($choice['message']['tool_calls'] ?? [] as $call) {
            $input = json_decode($call['function']['arguments'], true);
            $blocks[] = ['type' => 'tool_use', 'id' => $call['id'], 'name' => $call['function']['name'], 'input' => is_array($input) ? $input : ['invalid' => true]];
        }

        return [
            'model' => $json['model'] ?? $model,
            'content' => $blocks,
            'stop_reason' => match ($choice['finish_reason'] ?? null) {
                'stop' => 'end_turn',
                'tool_calls' => 'tool_use',
                'length' => 'max_tokens',
                'content_filter' => 'refusal',
                default => 'error',
            },
            'usage' => ['input_tokens' => $json['usage']['prompt_tokens'] ?? 0, 'output_tokens' => $json['usage']['completion_tokens'] ?? 0],
        ];
    }
}
