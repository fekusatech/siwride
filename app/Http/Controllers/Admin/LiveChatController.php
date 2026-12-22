<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Order;
use App\Services\Chat\ChatAssistant;
use App\Services\Chat\ChatSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class LiveChatController extends Controller
{
    public function __construct(private ChatSettings $settings) {}

    public function index(Request $request): Response
    {
        $this->presence($request);
        $this->prune();
        $filters = $request->validate([
            'status' => ['nullable', 'in:ai,waiting_human,human,closed'],
            'channel' => ['nullable', 'in:web,app'],
            'search' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $query = ChatConversation::query()->with(['customer:id,name,email', 'assignedAdmin:id,firstname,lastname', 'latestMessage:chat_messages.id,chat_messages.conversation_id,chat_messages.body'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['channel'] ?? null, fn ($query, $channel) => $query->where('channel', $channel))
            ->when($filters['date'] ?? null, fn ($query, $date) => $query->whereDate('last_message_at', $date))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($q) => $q
                ->where('contact_email', 'like', '%'.$search.'%')
                ->orWhere('handover_summary', 'like', '%'.$search.'%')
                ->orWhereHas('messages', fn ($m) => $m->where('body', 'like', '%'.$search.'%'))))
            ->orderByRaw("CASE WHEN status = 'waiting_human' THEN 0 ELSE 1 END")
            ->latest('last_message_at');

        return Inertia::render('Admin/LiveChat/Index', [
            'conversations' => $query->paginate(25)->withQueryString()->through(fn (ChatConversation $conversation) => [...$this->conversation($conversation), 'preview' => Str::limit($conversation->latestMessage?->body ?? '', 140)]),
            'filters' => $filters,
            'adminOnline' => $this->settings->adminOnline(),
            'waitingCount' => ChatConversation::where('status', 'waiting_human')->count(),
        ]);
    }

    public function usage(): Response
    {
        return Inertia::render('Admin/LiveChat/Usage', [
            'stats' => fn () => $this->stats(),
            'modelUsage' => fn () => Cache::remember('chat:monthly-model-usage:'.now('Asia/Makassar')->format('Y-m'), 30, fn () => $this->modelUsage()),
        ]);
    }

    public function show(Request $request, ChatConversation $conversation): Response
    {
        $this->presence($request);
        $conversation->load(['assignedAdmin:id,firstname,lastname', 'customer:id,name,email']);

        return Inertia::render('Admin/LiveChat/Show', [
            'conversation' => $this->conversation($conversation),
            'messages' => $conversation->messages()->with('admin:id,firstname,lastname')->orderBy('id')->get()->map(fn (ChatMessage $message) => [
                'id' => $message->id,
                'role' => $message->role,
                'body' => $message->body,
                'created_at' => $message->created_at?->toIso8601String(),
                'sender_name' => $message->admin?->name,
                'rating' => $message->rating,
                'tool_calls' => $message->tool_calls,
                'flag_note' => $message->flag_note,
                'links' => $message->meta['links'] ?? [],
            ]),
            'quickReplies' => $this->settings->get('chat_quick_replies'),
        ]);
    }

    public function takeOver(Request $request, ChatConversation $conversation): RedirectResponse
    {
        $data = $request->validate(['force' => ['nullable', 'boolean'], 'expected_admin_id' => ['nullable', 'integer']]);
        DB::transaction(function () use ($request, $conversation, $data) {
            $locked = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            abort_if($locked->status === 'closed', 409);
            if ($locked->status === 'human' && $locked->assigned_admin_id !== $request->user()->id) {
                abort_unless(($data['force'] ?? false) && (int) ($data['expected_admin_id'] ?? 0) === (int) $locked->assigned_admin_id, 409, 'This chat was assigned to another admin.');
            }
            $locked->update(['status' => 'human', 'assigned_admin_id' => $request->user()->id]);
            $this->systemMessage($locked, Str::before($request->user()->name, ' ').($locked->locale === 'id' ? ' mengambil alih percakapan.' : ' from the Siwride team has joined the conversation.'));
        });

        return back();
    }

    public function store(Request $request, ChatConversation $conversation): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $conversation, $data) {
            $locked = $this->assigned($request, $conversation);
            $locked->messages()->create([
                'role' => 'admin',
                'admin_id' => $request->user()->id,
                'body' => ChatAssistant::redact($data['body']),
                'in_api_history' => false,
            ]);
            $locked->update(['last_message_at' => now()]);
        });

        return back();
    }

    public function returnToAi(Request $request, ChatConversation $conversation): RedirectResponse
    {
        DB::transaction(function () use ($request, $conversation) {
            $locked = $this->assigned($request, $conversation);
            $locked->update(['status' => 'ai', 'assigned_admin_id' => null, 'meta' => [...($locked->meta ?? []), 'contact_requested' => false, 'handover_timeout_notified' => false, 'returned_to_ai' => true]]);
            $this->systemMessage($locked, $locked->locale === 'id' ? 'Percakapan dikembalikan ke asisten AI.' : 'The conversation has been returned to the AI assistant.');
        });

        return back();
    }

    public function close(Request $request, ChatConversation $conversation): RedirectResponse
    {
        DB::transaction(function () use ($request, $conversation) {
            $locked = $this->assigned($request, $conversation);
            $locked->update(['status' => 'closed', 'closed_at' => now()]);
            $this->systemMessage($locked, $locked->locale === 'id' ? 'Percakapan ditutup.' : 'The conversation was closed.');
        });

        return back();
    }

    public function flag(Request $request, ChatMessage $message): RedirectResponse
    {
        abort_unless($message->role === 'ai', 404);
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        $message->update(['flagged_by_admin_id' => $request->user()->id, 'flag_note' => ChatAssistant::redact($data['note'])]);

        return back();
    }

    private function assigned(Request $request, ChatConversation $conversation): ChatConversation
    {
        $locked = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);
        abort_unless($locked->status === 'human' && (int) $locked->assigned_admin_id === (int) $request->user()->id, 403);

        return $locked;
    }

    private function systemMessage(ChatConversation $conversation, string $body): void
    {
        $conversation->messages()->create(['role' => 'system', 'body' => $body, 'in_api_history' => false]);
        $conversation->update(['last_message_at' => now()]);
    }

    private function presence(Request $request): void
    {
        Cache::put('chat_admin_seen:'.$request->user()->id, now(), 90);
        Cache::put('chat:admin-online', true, 60);
    }

    private function prune(): void
    {
        if (! Cache::add('chat:prune', true, 60)) {
            return;
        }
        $now = now();
        ChatConversation::where('status', '!=', 'closed')->where('last_message_at', '<', $now->subDay())->update(['status' => 'closed', 'closed_at' => $now]);
        $ids = ChatConversation::where('last_message_at', '<', $now->subDays((int) $this->settings->get('chat_retention_days')))->limit(500)->pluck('id');
        ChatConversation::whereIn('id', $ids)->delete();
    }

    private function conversation(ChatConversation $conversation): array
    {
        return [
            'id' => $conversation->id,
            'channel' => $conversation->channel,
            'status' => $conversation->status,
            'locale' => $conversation->locale,
            'customer' => $conversation->customer,
            'assigned_admin_id' => $conversation->assigned_admin_id,
            'assigned_admin' => $conversation->assignedAdmin ? ['id' => $conversation->assignedAdmin->id, 'name' => $conversation->assignedAdmin->name] : null,
            'assigned_admin_name' => $conversation->assignedAdmin?->name,
            'contact_name' => $conversation->contact_name,
            'contact_email' => $conversation->contact_email,
            'contact_whatsapp' => $conversation->contact_whatsapp,
            'handover_reason' => $conversation->handover_reason,
            'handover_summary' => $conversation->handover_summary,
            'last_page' => $conversation->last_page,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'created_at' => $conversation->created_at?->toIso8601String(),
            'total_cost_usd' => $conversation->total_cost_usd,
        ];
    }

    private function modelUsage(): array
    {
        $month = now('Asia/Makassar')->startOfMonth()->setTimezone(config('app.timezone'));
        $totals = [];
        foreach (ChatMessage::query()->where('created_at', '>=', $month)->whereNotNull('cost_usd')
            ->select(['id', 'model', 'meta', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'cost_usd'])->lazyById() as $message) {
            $requests = $message->meta['api_requests'] ?? [];
            if (! $requests && ($message->input_tokens || $message->output_tokens)) {
                $requests = [$message->only(['model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'cost_usd'])];
            }
            foreach ($requests as $request) {
                $model = $request['model'] ?? $message->model;
                if (! $model) {
                    continue;
                }
                $totals[$model] ??= ['model' => $model, 'requests' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'cached_tokens' => 0, 'cost_usd' => 0.0];
                $totals[$model]['requests']++;
                $totals[$model]['input_tokens'] += $request['input_tokens'] ?? 0;
                $totals[$model]['output_tokens'] += $request['output_tokens'] ?? 0;
                $totals[$model]['cached_tokens'] += ($request['cache_read_tokens'] ?? 0) + ($request['cache_write_tokens'] ?? 0);
                $totals[$model]['cost_usd'] += (float) ($request['cost_usd'] ?? 0);
            }
        }

        return array_values($totals);
    }

    private function stats(): array
    {
        $today = now('Asia/Makassar')->startOfDay()->setTimezone(config('app.timezone'));
        $month = now('Asia/Makassar')->startOfMonth()->setTimezone(config('app.timezone'));
        $seven = ChatConversation::where('created_at', '>=', $today->subDays(6));
        $count = (clone $seven)->count();
        $handover = (clone $seven)->whereNotNull('handover_at')->count();
        $rated = ChatMessage::where('role', 'ai')->whereNotNull('rating');
        $usage = ChatMessage::whereNotNull('cost_usd');

        return [
            'today' => ChatConversation::where('created_at', '>=', $today)->count(),
            'seven_days' => $count,
            'handover_percent' => $count ? round(100 * $handover / $count, 1) : 0,
            'ai_only_percent' => $count ? round(100 * ($count - $handover) / $count, 1) : 0,
            'positive_ratings' => (clone $rated)->where('rating', 1)->count(),
            'negative_ratings' => (clone $rated)->where('rating', -1)->count(),
            'cost_today' => (float) (clone $usage)->where('created_at', '>=', $today)->sum('cost_usd'),
            'cost_month' => (float) (clone $usage)->where('created_at', '>=', $month)->sum('cost_usd'),
            'average_latency_ms' => (int) (clone $usage)->avg('latency_ms'),
            'errors' => ChatMessage::whereIn('stop_reason', ['error', 'refusal', 'max_tokens'])->where('created_at', '>=', $today)->count(),
            'attributed_bookings' => Order::whereNotNull('chat_conversation_id')->count(),
            'booking_clicks' => ChatMessage::whereNotNull('meta->link_clicked_at')->count(),
        ];
    }
}
