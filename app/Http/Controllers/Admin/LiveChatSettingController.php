<?php

namespace App\Http\Controllers\Admin;

use Anthropic\Client;
use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Models\Setting;
use App\Services\Chat\ChatSettings;
use App\Services\Chat\GroqChatClient;
use App\Services\Chat\KnowledgeBuilder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LiveChatSettingController extends Controller
{
    public function __construct(private ChatSettings $settings, private KnowledgeBuilder $knowledge) {}

    public function edit(Request $request): Response
    {
        $section = $request->query('section');
        $section = in_array($section, ['assistant', 'knowledge', 'operations'], true) ? $section : 'assistant';

        return Inertia::render('Admin/LiveChat/Settings', [
            'settings' => $this->settings->all(),
            'defaults' => ChatSettings::DEFAULTS,
            'providerModels' => $this->settings->providerModels(),
            'configuredProviders' => collect(array_keys($this->settings->providerModels()))
                ->mapWithKeys(fn (string $provider) => [$provider => filled($this->settings->credential($provider))]),
            'section' => $section,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $models = $this->settings->providerModels();
        $provider = $request->input('chat_provider', $this->settings->get('chat_provider'));
        $fallbackProvider = $request->input('chat_fallback_provider', $this->settings->get('chat_fallback_provider'));
        $data = $request->validate([
            'chat_enabled' => ['sometimes', 'boolean'],
            'chat_web_enabled' => ['sometimes', 'boolean'],
            'chat_app_enabled' => ['sometimes', 'boolean'],
            'chat_ai_enabled' => ['sometimes', 'boolean'],
            'chat_provider' => ['sometimes', 'string', Rule::in(array_keys($models))],
            'chat_model' => ['required_with:chat_provider', 'string', Rule::in(is_string($provider) ? ($models[$provider] ?? []) : [])],
            'chat_api_key' => ['nullable', 'string', 'max:512', 'regex:/^[!-~]+$/D'],
            'chat_fallback_enabled' => ['sometimes', 'boolean'],
            'chat_fallback_provider' => ['sometimes', 'string', Rule::in(array_keys($models))],
            'chat_fallback_model' => ['required_with:chat_fallback_provider', 'string', Rule::in(is_string($fallbackProvider) ? ($models[$fallbackProvider] ?? []) : [])],
            'chat_fallback_api_key' => ['nullable', 'string', 'max:512', 'regex:/^[!-~]+$/D'],
            'chat_custom_knowledge' => ['nullable', 'string', 'max:12000'],
            'chat_effort' => ['sometimes', 'in:low,medium,high'],
            'chat_daily_budget_usd' => ['sometimes', 'numeric', 'min:0', 'max:1000'],
            'chat_business_hours' => ['sometimes', 'array:start,end'],
            'chat_business_hours.start' => ['required_with:chat_business_hours', 'date_format:H:i'],
            'chat_business_hours.end' => ['required_with:chat_business_hours', 'date_format:H:i'],
            'chat_handover_timeout_min' => ['sometimes', 'integer', 'min:1', 'max:120'],
            'chat_welcome_en' => ['sometimes', 'string', 'max:1000'],
            'chat_welcome_id' => ['sometimes', 'string', 'max:1000'],
            'chat_quick_questions' => ['sometimes', 'array:en,id'],
            'chat_quick_questions.*' => ['array', 'max:4'],
            'chat_quick_questions.*.*' => ['string', 'max:1000'],
            'chat_quick_replies' => ['sometimes', 'array:en,id'],
            'chat_quick_replies.*' => ['array', 'max:20'],
            'chat_quick_replies.*.*' => ['string', 'max:1000'],
            'chat_extra_instructions' => ['nullable', 'string', 'max:3000'],
            'chat_notify_whatsapp_group' => ['sometimes', 'boolean'],
            'chat_retention_days' => ['sometimes', 'integer', 'min:1', 'max:3650'],
        ]);
        if (($data['chat_fallback_enabled'] ?? false) && $provider === $fallbackProvider
            && ($data['chat_model'] ?? $this->settings->get('chat_model')) === ($data['chat_fallback_model'] ?? $this->settings->get('chat_fallback_model'))) {
            throw ValidationException::withMessages(['chat_fallback_model' => 'Choose a backup model different from the primary model.']);
        }
        DB::transaction(function () use ($data, $provider, $fallbackProvider) {
            if (filled($data['chat_api_key'] ?? null)) {
                $this->settings->storeCredential($provider, $data['chat_api_key']);
            }
            if ($fallbackProvider !== $provider && filled($data['chat_fallback_api_key'] ?? null)) {
                $this->settings->storeCredential($fallbackProvider, $data['chat_fallback_api_key']);
            }
            unset($data['chat_api_key'], $data['chat_fallback_api_key']);
            foreach ($data as $key => $value) {
                Setting::setValue($key, is_array($value) || is_bool($value) ? json_encode($value) : $value);
            }
        });

        return back()->with('success', 'Live chat settings saved.');
    }

    public function testProvider(GroqChatClient $groq): JsonResponse
    {
        $provider = $this->settings->get('chat_provider');
        $model = $this->settings->get('chat_model');
        $key = $this->settings->credential($provider);
        if (blank($key)) {
            return response()->json(['message' => 'Save an API key for the selected provider first.'], 422);
        }
        try {
            $prompt = [['role' => 'user', 'content' => 'Reply with the word OK.']];
            if ($provider === 'groq') {
                $reply = $groq->complete($key, $model, [], $prompt);
                $ok = $reply['stop_reason'] === 'end_turn' && filled($reply['content']);
            } else {
                $reply = app(Client::class)->messages->create(maxTokens: 128, messages: $prompt, model: $model, outputConfig: ['effort' => 'low']);
                $ok = filled($reply->content);
            }
        } catch (RequestException $exception) {
            $message = match ($exception->response->status()) {
                401 => 'Groq rejected the API key. Check or replace the saved key.',
                403 => 'Groq denied access. Check the API key permissions and project limits.',
                404 => 'This model is unavailable for the Groq key. Select another model.',
                429 => 'Groq rate limit reached. Try again later or check your quota.',
                default => 'Groq returned HTTP '.$exception->response->status().'. Try again or check the provider status.',
            };

            return response()->json(['message' => $message], 502);
        } catch (ConnectionException) {
            return response()->json(['message' => 'Could not reach Groq from the server. Try again shortly.'], 502);
        } catch (\Exception) {
            $ok = false;
        }

        return $ok
            ? response()->json(['message' => 'Connection successful. The selected model responded.'])
            : response()->json(['message' => 'Model request failed. Check the API key, model availability and provider quota.'], 502);
    }

    public function knowledge(): JsonResponse
    {
        $knowledge = $this->knowledge->instructions()."\n\n".$this->knowledge->build();

        return response()->json(['knowledge' => $knowledge, 'estimated_tokens' => (int) ceil(mb_strlen($knowledge) / 4)]);
    }

    public function purge(): RedirectResponse
    {
        $ids = ChatConversation::where('last_message_at', '<', now()->subDays((int) $this->settings->get('chat_retention_days')))->limit(500)->pluck('id');
        ChatConversation::whereIn('id', $ids)->delete();

        return back()->with('success', $ids->count().' expired conversations removed.');
    }
}
