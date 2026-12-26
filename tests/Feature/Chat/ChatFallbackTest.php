<?php

use App\Models\ChatMessage;
use App\Models\Setting;
use App\Services\Chat\ChatSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->withoutVite();
    foreach ([
        'chat_enabled' => 'true',
        'chat_ai_enabled' => 'true',
        'chat_notify_whatsapp_group' => 'false',
        'chat_provider' => 'groq',
        'chat_model' => 'openai/gpt-oss-20b',
        'chat_fallback_enabled' => 'true',
        'chat_fallback_provider' => 'groq',
        'chat_fallback_model' => 'openai/gpt-oss-120b',
    ] as $key => $value) {
        Setting::setValue($key, $value);
    }
    app(ChatSettings::class)->storeCredential('groq', 'gsk_test_only');
    $this->visitor = ['X-Chat-Visitor' => bin2hex(random_bytes(32))];
});

it('uses fallback for classification and subsequent answer, tracking its actual usage', function (string $route) {
    $reply = fn (string $text) => ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => $text]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20]];
    Http::preventStrayRequests()->fake(['https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
        ->push(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '30'])
        ->push($reply('ALLOW_SERVICES'))
        ->push($reply('We offer airport transfers.'))]);

    $response = $this->postJson(route($route), ['body' => 'What vehicles are available?'], $this->visitor)
        ->assertOk()->assertJsonPath('messages.1.body', 'We offer airport transfers.');
    $message = ChatMessage::findOrFail($response->json('messages.1.id'));
    expect($message->model)->toBe('openai/gpt-oss-120b')
        ->and($message->meta['provider'])->toBe('groq')
        ->and($message->input_tokens)->toBe(200)
        ->and((float) $message->cost_usd)->toBe(0.000054)
        ->and(Cache::has('chat:provider-cooldown:groq:openai/gpt-oss-20b'))->toBeTrue();
    Http::assertSentCount(3);
    $requests = Http::recorded()->pluck(0)->all();
    expect($requests[0]['model'])->toBe('openai/gpt-oss-20b')
        ->and($requests[1]['model'])->toBe('openai/gpt-oss-120b')
        ->and(isset($requests[1]['tools']))->toBeFalse()
        ->and($requests[2]['model'])->toBe('openai/gpt-oss-120b')
        ->and(isset($requests[2]['tools']))->toBeTrue();
})->with(['chat.messages.store', 'api.customer.chat.messages.store']);

it('keeps completed tool results when an answer fails over', function () {
    Http::preventStrayRequests()->fake(['https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
        ->push(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'ALLOW_BOOKING']]]])
        ->push(['choices' => [['finish_reason' => 'tool_calls', 'message' => ['tool_calls' => [
            ['id' => 'call_booking', 'function' => ['name' => 'list_my_bookings', 'arguments' => '{}']],
        ]]]]])
        ->push(['error' => ['code' => 'service_unavailable']], 503)
        ->push(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'Please log in.']]]])]);

    $response = $this->postJson(route('chat.messages.store'), ['body' => 'Show my bookings'], $this->visitor)
        ->assertOk()->assertJsonPath('messages.1.body', 'Please log in.');
    $message = ChatMessage::findOrFail($response->json('messages.1.id'));
    expect($message->model)->toBe('openai/gpt-oss-120b')
        ->and($message->tool_calls)->toHaveCount(1);
    Http::assertSentCount(4);
    Http::assertSent(fn (Request $request) => $request['model'] === 'openai/gpt-oss-120b'
        && collect($request['messages'])->contains(fn (array $entry) => ($entry['tool_call_id'] ?? null) === 'call_booking'));
});

it('recovers the first response without a second model call', function (string $route) {
    Http::preventStrayRequests()->fake(['https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
        ->push(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'ALLOW_SERVICES']]]])
        ->push(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'Airport transfers.']]]])]);
    $headers = $this->visitor + ['Idempotency-Key' => bin2hex(random_bytes(16))];
    $body = ['body' => 'What vehicles are available?'];
    $url = route($route);
    $first = $this->postJson($url, $body, $headers)->assertOk()->assertJsonPath('messages.1.body', 'Airport transfers.');
    $id = $first->json('conversation.id');
    $this->postJson($url, $body, $headers)->assertOk()->assertExactJson($first->json());
    $this->postJson($url, ['body' => 'Other'], $headers)->assertConflict();
    $this->getJson(route($route === 'chat.messages.store' ? 'api.customer.chat.conversations.show' : 'chat.conversations.show', $id), $headers)->assertNotFound();
    expect(ChatMessage::whereConversationId($id)->count())->toBe(2)
        ->and(ChatMessage::findOrFail($first->json('messages.1.id'))->model)->toBe('openai/gpt-oss-20b');
    Http::assertSentCount(2);
})->with(['chat.messages.store', 'api.customer.chat.messages.store']);
