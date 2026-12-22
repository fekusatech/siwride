<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Customer;
use App\Models\Setting;
use App\Services\Chat\ChatAssistant;
use App\Services\Chat\ChatSettings;
use App\Services\Chat\ChatTools;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ChatController extends Controller
{
    public function __construct(private ChatSettings $settings, private ChatAssistant $assistant, private ChatTools $tools) {}

    public function config(Request $request): JsonResponse
    {
        $locale = in_array($request->query('locale'), ['en', 'id'], true) ? $request->query('locale') : 'en';
        $questions = $this->settings->get('chat_quick_questions');

        return response()->json([
            'enabled' => $this->enabled($request),
            'admin_online' => $this->settings->adminOnline(),
            'ai_enabled' => (bool) $this->settings->get('chat_ai_enabled'),
            'locale' => $locale,
            'welcome' => $this->settings->get('chat_welcome_'.$locale),
            'welcome_en' => $this->settings->get('chat_welcome_en'),
            'welcome_id' => $this->settings->get('chat_welcome_id'),
            'quick_questions' => $questions,
            'business_hours' => $this->settings->get('chat_business_hours'),
            'company_phone' => Setting::getValue('company_phone', ''),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->enabled($request), 503);
        $token = $this->token($request);
        $data = $request->validate([
            'conversation_id' => ['nullable', 'ulid'],
            'body' => ['required', 'string', 'max:1000'],
            'page' => ['nullable', 'string', 'max:255'],
            'locale_hint' => ['nullable', Rule::in(['en', 'id'])],
            'recaptcha_token' => ['nullable', 'string'],
        ]);
        $keys = ['chat:minute:'.$token => [10, 60], 'chat:hour:'.$token => [60, 3600], 'chat:ip:'.$this->ipHash($request) => [100, 3600]];
        foreach ($keys as $key => [$limit, $seconds]) {
            abort_if(RateLimiter::tooManyAttempts($key, $limit), 429);
        }
        $lock = Cache::lock('chat:send:'.$token, 300);
        abort_unless($lock->get(), 409, 'A message is already being processed.');

        try {
            $conversation = $this->activeConversation($request, $data['conversation_id'] ?? null, $token);
            $customer = $this->customer($request);
            if (! $conversation) {
                $conversation = ChatConversation::create([
                    'channel' => $this->channel($request),
                    'visitor_token_hash' => $token,
                    'customer_id' => $customer?->id,
                    'status' => 'ai',
                    'locale' => $data['locale_hint'] ?? 'en',
                    'ip_hash' => $this->ipHash($request),
                    'user_agent' => Str::limit($request->userAgent() ?? '', 255, ''),
                    'last_message_at' => now(),
                ]);
            }
            foreach ($keys as $key => [$limit, $seconds]) {
                RateLimiter::hit($key, $seconds);
            }

            $message = DB::transaction(function () use ($conversation, $data, $customer) {
                $locked = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);
                abort_if($locked->status === 'closed', 409);
                $locked->update([
                    'customer_id' => $customer?->id ?? $locked->customer_id,
                    'locale' => $data['locale_hint'] ?? $locked->locale,
                    'last_page' => isset($data['page']) ? Str::before($data['page'], '?') : $locked->last_page,
                    'last_message_at' => now(),
                    'visitor_message_count' => $locked->visitor_message_count + 1,
                ]);

                return $locked->messages()->create([
                    'role' => 'visitor',
                    'body' => ChatAssistant::redact($data['body']),
                    'in_api_history' => false,
                ]);
            });

            $conversation->refresh();
            if ($conversation->status === 'ai') {
                if (! $this->settings->get('chat_ai_enabled') || ! $this->assistant->budgetAvailable()) {
                    $this->tools->run('request_human', ['reason' => 'cannot_answer', 'summary' => 'AI unavailable. Visitor needs assistance.'], $conversation, $request);
                } else {
                    $this->assistant->respond($conversation, $message, $request);
                }
            }

            return $this->payload($conversation->fresh(), $message->id - 1);
        } finally {
            $lock->release();
        }
    }

    public function show(Request $request, ChatConversation $conversation): JsonResponse
    {
        $this->authorizeVisitor($request, $conversation);
        $data = $request->validate(['after' => ['nullable', 'integer', 'min:0']]);
        $this->expire($conversation);
        $this->waitingTimeout($conversation);

        return $this->payload($conversation->fresh(), (int) ($data['after'] ?? 0));
    }

    public function contact(Request $request, ChatConversation $conversation): JsonResponse
    {
        $this->authorizeVisitor($request, $conversation);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'required_without:whatsapp', 'email', 'max:254'],
            'whatsapp' => ['nullable', 'required_without:email', 'regex:/^\+?[0-9 ()-]{7,24}$/'],
        ]);
        abort_if($conversation->status === 'closed', 409);
        $conversation->update(['contact_name' => ChatAssistant::redact($data['name']), 'contact_email' => $data['email'] ?? null, 'contact_whatsapp' => isset($data['whatsapp']) ? ChatAssistant::redact($data['whatsapp']) : null]);

        return $this->payload($conversation->fresh(), 0);
    }

    public function rating(Request $request, ChatMessage $message): JsonResponse
    {
        $this->authorizeVisitor($request, $message->conversation);
        abort_unless($message->role === 'ai' && filled($message->body), 404);
        $data = $request->validate(['rating' => ['required', 'integer', Rule::in([1, -1])]]);
        $message->update(['rating' => $data['rating']]);

        return response()->json(['rating' => $message->rating]);
    }

    public function linkClick(Request $request, ChatMessage $message): JsonResponse
    {
        $this->authorizeVisitor($request, $message->conversation);
        abort_unless($message->role === 'ai' && collect($message->meta['links'] ?? [])->contains('kind', 'booking'), 404);
        $message->update(['meta' => [...($message->meta ?? []), 'link_clicked_at' => now()->toIso8601String()]]);

        return response()->json(['ok' => true]);
    }

    public function handover(Request $request, ChatConversation $conversation): JsonResponse
    {
        $this->authorizeVisitor($request, $conversation);
        abort_unless($this->enabled($request), 503);
        $lastId = (int) $conversation->messages()->max('id');
        $this->tools->run('request_human', ['reason' => 'visitor_request', 'summary' => 'Visitor requested human assistance.'], $conversation, $request);

        return $this->payload($conversation->fresh(), $lastId);
    }

    public function close(Request $request, ChatConversation $conversation): JsonResponse
    {
        $this->authorizeVisitor($request, $conversation);
        $conversation->update(['status' => 'closed', 'closed_at' => now()]);

        return $this->payload($conversation->fresh(), 0);
    }

    private function token(Request $request): string
    {
        $token = $request->header('X-Chat-Visitor', '');
        abort_unless(is_string($token) && preg_match('/^(?:[a-fA-F0-9]{64}|[A-Za-z0-9_-]{43})$/D', $token), 422, 'Invalid visitor token.');

        return hash('sha256', $token);
    }

    private function channel(Request $request): string
    {
        return $request->is('api/*') ? 'app' : 'web';
    }

    private function customer(Request $request): ?Customer
    {
        $customer = $this->channel($request) === 'app' ? $request->user('sanctum-customer') : $request->user('customer');
        abort_if($this->channel($request) === 'app' && $request->bearerToken() && ! $customer instanceof Customer, 401);

        return $customer instanceof Customer ? $customer : null;
    }

    private function enabled(Request $request): bool
    {
        return (bool) $this->settings->get('chat_enabled') && (bool) $this->settings->get('chat_'.$this->channel($request).'_enabled');
    }

    private function ipHash(Request $request): string
    {
        return hash_hmac('sha256', $request->ip() ?? '', (string) config('app.key'));
    }

    private function authorizeVisitor(Request $request, ChatConversation $conversation): void
    {
        abort_unless(hash_equals($conversation->visitor_token_hash, $this->token($request)) && $conversation->channel === $this->channel($request), 404);
        abort_if($conversation->customer_id !== null && (int) $conversation->customer_id !== (int) $this->customer($request)?->id, 404);
    }

    private function activeConversation(Request $request, ?string $id, string $token): ?ChatConversation
    {
        $conversation = $id ? ChatConversation::findOrFail($id) : ChatConversation::query()
            ->where('visitor_token_hash', $token)
            ->where('channel', $this->channel($request))
            ->where('status', '!=', 'closed')
            ->where(fn ($query) => $query->whereNull('customer_id')->orWhere('customer_id', $this->customer($request)?->id))
            ->latest('last_message_at')->first();
        if ($conversation) {
            $this->authorizeVisitor($request, $conversation);
            $this->expire($conversation);
            if ($conversation->status === 'closed' || $conversation->visitor_message_count >= 40) {
                $conversation->update(['status' => 'closed', 'closed_at' => now()]);

                return null;
            }
        }

        return $conversation;
    }

    private function expire(ChatConversation $conversation): void
    {
        if ($conversation->status !== 'closed' && $conversation->last_message_at?->lt(now()->subDay())) {
            $conversation->update(['status' => 'closed', 'closed_at' => now()]);
        }
    }

    private function waitingTimeout(ChatConversation $conversation): void
    {
        if ($conversation->status !== 'waiting_human') {
            return;
        }
        DB::transaction(function () use ($conversation) {
            $locked = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if ($locked->status !== 'waiting_human' || ($locked->meta['handover_timeout_notified'] ?? false)) {
                return;
            }
            if ($locked->handover_at?->gt(now()->subMinutes((int) $this->settings->get('chat_handover_timeout_min')))) {
                return;
            }
            $locked->update(['meta' => [...($locked->meta ?? []), 'handover_timeout_notified' => true, 'contact_requested' => true]]);
            $locked->messages()->create(['role' => 'system', 'body' => $locked->locale === 'id' ? 'Tim kami belum tersedia. Silakan tinggalkan kontak Anda agar kami dapat menghubungi Anda.' : 'Our team is not available yet. Please leave your contact details so we can follow up.', 'in_api_history' => false]);
        });
    }

    private function payload(ChatConversation $conversation, int $after): JsonResponse
    {
        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'status' => $conversation->status,
                'admin_online' => $this->settings->adminOnline(),
                'assigned_admin_name' => $conversation->assignedAdmin ? Str::before($conversation->assignedAdmin->name, ' ') : null,
                'contact_requested' => (bool) ($conversation->meta['contact_requested'] ?? $conversation->meta['handover_timeout_notified'] ?? false),
                'contact_required' => (bool) ($conversation->meta['contact_requested'] ?? $conversation->meta['handover_timeout_notified'] ?? false),
                'contact_submitted' => filled($conversation->contact_email) || filled($conversation->contact_whatsapp),
            ],
            'messages' => $conversation->messages()->with('admin')->where('id', '>', $after)->where('body', '!=', '')->orderBy('id')->get()->map(fn (ChatMessage $message) => [
                'id' => $message->id,
                'role' => $message->role,
                'body' => $message->body,
                'links' => $message->meta['links'] ?? [],
                'sender_name' => $message->admin ? Str::before($message->admin->name, ' ') : null,
                'created_at' => $message->created_at?->toIso8601String(),
                'can_rate' => $message->role === 'ai',
                'rating' => $message->rating,
            ]),
        ]);
    }
}
