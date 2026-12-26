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
            'new_conversation' => ['sometimes', 'boolean'],
            'body' => ['required', 'string', 'max:1000'],
            'page' => ['nullable', 'string', 'max:255'],
            'locale_hint' => ['nullable', Rule::in(['en', 'id'])],
            'recaptcha_token' => ['nullable', 'string'],
        ]);
        $keys = ['chat:minute:'.$token => [10, 60], 'chat:hour:'.$token => [60, 3600], 'chat:ip:'.$this->ipHash($request) => [100, 3600]];
        $key = $request->header('Idempotency-Key');
        if ($key !== null) {
            abort_unless(is_string($key) && preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $key), 422, 'Invalid idempotency key.');
        }
        $requestHash = $key === null ? null : hash('sha256', ($this->channel($request) === 'web' ? 'web:' : '').$token.':'.$key);
        $lock = Cache::lock('chat:send:'.$token, 300);
        abort_unless($lock->get(), 409, 'A message is already being processed.');

        try {
            if ($requestHash !== null) {
                $previous = ChatMessage::where('request_hash', $requestHash)->first();
                if ($previous) {
                    $this->authorizeVisitor($request, $previous->conversation);
                    abort_if($previous->body !== ChatAssistant::redact($data['body']), 409, 'Message already sent with another body.');

                    return $this->payload($previous->conversation, 0);
                }
            }
            foreach ($keys as $key => [$limit, $seconds]) {
                abort_if(RateLimiter::tooManyAttempts($key, $limit), 429);
            }
            $conversation = ($data['new_conversation'] ?? false) ? null : $this->activeConversation($request, $data['conversation_id'] ?? null, $token);
            $customer = $this->customer($request);
            foreach ($keys as $key => [$limit, $seconds]) {
                RateLimiter::hit($key, $seconds);
            }

            $message = DB::transaction(function () use ($conversation, $data, $customer, $request, $token, $requestHash) {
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
                    'request_hash' => $requestHash,
                    'body' => ChatAssistant::redact($data['body']),
                    'in_api_history' => false,
                ]);
            });

            $conversation = $message->conversation;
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

    public function index(Request $request): JsonResponse
    {
        abort_unless($this->enabled($request), 503);
        $token = $this->token($request);
        $customer = $this->customer($request);
        $data = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $query = ChatConversation::query()
            ->select(['id', 'channel', 'status', 'last_message_at'])
            ->addSelect(['title' => ChatMessage::select('body')->whereColumn('conversation_id', 'chat_conversations.id')
                ->where('role', 'visitor')->oldest('id')->limit(1)])
            ->whereNotNull('last_message_at');
        if ($customer) {
            $query->where('customer_id', $customer->id);
        } else {
            $query->whereNull('customer_id')->where('visitor_token_hash', $token)->where('channel', $this->channel($request));
        }
        if (filled($data['q'] ?? null)) {
            $term = addcslashes($data['q'], '\\%_');
            $query->whereHas('messages', fn ($messages) => $messages->where('body', 'like', '%'.$term.'%'));
        }
        $chats = $query->latest('last_message_at')->latest('id')->simplePaginate(20);
        $today = now('Asia/Makassar')->startOfDay();

        return response()->json([
            'items' => $chats->map(function (ChatConversation $chat) use ($today): array {
                $date = $chat->last_message_at->copy()->timezone('Asia/Makassar');

                return [
                    'id' => $chat->id,
                    'title' => Str::limit(Str::squish($chat->title ?? ''), 70),
                    'channel' => $chat->channel,
                    'date' => $date->toDateString(),
                    'group' => match (true) {
                        $date->gte($today) => 'today',
                        $date->gte($today->copy()->subDay()) => 'yesterday',
                        $date->gte($today->copy()->subDays(7)) => 'week',
                        default => 'older',
                    },
                    'closed' => $chat->status === 'closed' || $date->lt(now()->subDay()),
                ];
            }),
            'more' => $chats->hasMorePages(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, ChatConversation $conversation): JsonResponse
    {
        $this->authorizeVisitor($request, $conversation, true);
        $data = $request->validate(['after' => ['nullable', 'integer', 'min:0']]);
        if ($conversation->channel !== $this->channel($request)) {
            return $this->payload($conversation, 0, true);
        }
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

    private function authorizeVisitor(Request $request, ChatConversation $conversation, bool $read = false): void
    {
        $token = $this->token($request);
        abort_unless($read || $conversation->channel === $this->channel($request), 404);
        if ($conversation->customer_id !== null) {
            abort_unless((int) $conversation->customer_id === (int) $this->customer($request)?->id, 404);

            return;
        }
        abort_unless($conversation->channel === $this->channel($request) && hash_equals($conversation->visitor_token_hash, $token), 404);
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

    private function payload(ChatConversation $conversation, int $after, bool $readOnly = false): JsonResponse
    {
        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'read_only' => $readOnly || $conversation->status === 'closed',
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
                'links' => $readOnly ? [] : ($message->meta['links'] ?? []),
                'sender_name' => $message->admin ? Str::before($message->admin->name, ' ') : null,
                'created_at' => $message->created_at?->toIso8601String(),
                'can_rate' => ! $readOnly && $message->role === 'ai',
                'rating' => $message->rating,
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }
}
