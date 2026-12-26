<?php

namespace App\Services\Chat;

use App\Http\Controllers\LocationSearchController;
use App\Models\ActivityBooking;
use App\Models\ChatConversation;
use App\Models\Customer;
use App\Models\DriverServiceBooking;
use App\Models\Order;
use App\Models\VehicleCategory;
use App\Services\CustomerBookingAccess;
use App\Services\CustomerTransferPricingService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ChatTools
{
    public function __construct(
        private CustomerBookingAccess $access,
        private CustomerTransferPricingService $pricing,
        private LocationSearchController $locations,
        private ChatSettings $settings,
        private WhatsAppService $whatsapp,
    ) {}

    public function definitions(): array
    {
        $optional = ['type' => ['string', 'null']];
        $string = ['type' => 'string'];
        $integer = ['type' => ['integer', 'null']];
        $tools = [
            'get_price_quote' => ['Get transfer prices, or clarify ambiguous locations using candidate IDs.', [
                'pickup' => $string, 'dropoff' => $string, 'pickup_place_id' => $optional, 'dropoff_place_id' => $optional, 'passengers' => $integer,
            ]],
            'check_booking' => ['Check a guest booking using the booking code and email.', ['booking_code' => $string, 'email' => $string]],
            'list_my_bookings' => ['List the latest bookings owned by the logged-in customer.', []],
            'create_booking_link' => ['Create a prefilled booking page link.', [
                'pickup_place_id' => $optional, 'dropoff_place_id' => $optional, 'pickup' => $optional, 'dropoff' => $optional,
                'date' => $optional, 'time' => $optional, 'passengers' => $integer,
                'trip_type' => ['type' => ['string', 'null'], 'enum' => ['one_way', 'round_trip', null]],
                'return_date' => $optional, 'return_time' => $optional, 'vehicle_category_id' => $integer,
            ]],
            'request_human' => ['Ask the team to take over, with a brief summary.', [
                'reason' => ['type' => 'string', 'enum' => ['visitor_request', 'complaint', 'refund_or_change', 'payment_problem', 'emergency', 'cannot_answer', 'other']],
                'summary' => $string,
            ]],
        ];

        return collect($tools)->map(fn (array $data, string $name): array => [
            'name' => $name, 'description' => $data[0], 'strict' => true,
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) $data[1], 'required' => array_keys($data[1])],
        ])->values()->all();
    }

    public function run(string $name, array $input, ChatConversation $conversation, Request $request): array
    {
        $definition = collect($this->definitions())->firstWhere('name', $name);
        if ($definition !== null) {
            $schema = (array) $definition['inputSchema']['properties'];
            foreach ($input as $key => $value) {
                $type = match (true) {
                    is_string($value) => 'string',
                    is_int($value) => 'integer',
                    $value === null => 'null',
                    default => 'unsupported',
                };
                if (! isset($schema[$key]) || ! in_array($type, (array) $schema[$key]['type'], true) || (isset($schema[$key]['enum']) && ! in_array($value, $schema[$key]['enum'], true))) {
                    return ['data' => ['error' => 'invalid_input'], 'is_error' => true];
                }
            }
        }
        $data = match ($name) {
            'get_price_quote' => $this->quote($input, $conversation),
            'check_booking' => $this->checkBooking($input, $conversation, $request),
            'list_my_bookings' => $this->listBookings($conversation, $request),
            'create_booking_link' => $this->bookingLink($input, $conversation),
            'request_human' => $this->requestHuman($input, $conversation),
            default => ['error' => 'unknown_tool'],
        };

        return ['data' => $data, 'is_error' => isset($data['error'])];
    }

    private function customer(ChatConversation $conversation, Request $request): ?Customer
    {
        $customer = $request->user($conversation->channel === 'app' ? 'sanctum-customer' : 'customer');

        return $customer instanceof Customer ? $customer : null;
    }

    private function checkBooking(array $input, ChatConversation $conversation, Request $request): array
    {
        $keys = ['chat:booking:'.$conversation->id, 'chat:booking:ip:'.hash_hmac('sha256', (string) $request->ip(), config('app.key'))];
        foreach ($keys as $key) {
            if (RateLimiter::tooManyAttempts($key, 5)) {
                return ['error' => 'too_many_attempts', 'retry_after_minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)];
            }
        }
        $customer = $this->customer($conversation, $request);
        $booking = $this->access->find('booking', (string) ($input['booking_code'] ?? ''))
            ?? $this->access->find('driver-service', (string) ($input['booking_code'] ?? ''));
        if ($booking === null || blank($booking->customer_email) || ! filter_var($input['email'] ?? '', FILTER_VALIDATE_EMAIL) || strcasecmp(trim((string) $booking->customer_email), trim((string) ($input['email'] ?? ''))) !== 0 || ($customer && (int) $booking->customer_id !== (int) $customer->id)) {
            foreach ($keys as $key) {
                RateLimiter::hit($key, 600);
            }

            return ['error' => 'not_found_or_mismatch'];
        }
        if ($conversation->channel === 'web') {
            $this->access->grant($request, $booking);
        }

        return $this->bookingData($booking, $conversation);
    }

    private function listBookings(ChatConversation $conversation, Request $request): array
    {
        $customer = $this->customer($conversation, $request);
        if (! $customer) {
            return ['error' => 'not_logged_in'];
        }
        $bookings = collect([Order::class, ActivityBooking::class, DriverServiceBooking::class])
            ->flatMap(fn (string $model) => $model::query()->whereBelongsTo($customer)->latest('created_at')->limit(5)->get())
            ->sortByDesc('created_at')->take(5)->values();

        return ['status' => 'ok', 'bookings' => $bookings->map(fn ($booking): array => $this->bookingData($booking, $conversation))->all()];
    }

    private function bookingData(Order|ActivityBooking|DriverServiceBooking $booking, ChatConversation $conversation): array
    {
        $type = match (true) {
            $booking instanceof ActivityBooking => 'activity',
            $booking instanceof DriverServiceBooking => 'driver_service',
            $booking->rs_schedule_id !== null => 'ride_sharing',
            default => 'airport_transfer',
        };
        $detailRoute = match ($type) {
            'activity' => 'activities.booking.detail',
            'driver_service' => 'driver-services.booking.detail',
            default => 'booking.show',
        };

        return [
            'status' => 'ok', 'type' => $type, 'booking_code' => $booking->booking_code,
            'booking_status' => $booking->status, 'payment_status' => $booking->payment_status,
            ...($booking instanceof Order ? [
                'trip' => $booking->trip_type, 'pickup_at' => $booking->date?->format('Y-m-d').' '.$booking->time.' WITA',
                'pickup' => $booking->pickup_address, 'dropoff' => $booking->dropoff_address,
                'vehicle' => $booking->vehicleCategory?->title, 'passengers' => $booking->passengers, 'flight_number' => $booking->flight_number,
                'driver_assigned' => $booking->driver_id !== null,
                'driver_first_name' => $booking->driver ? str($booking->driver->name)->before(' ')->toString() : null,
                'vehicle_plate' => $booking->driver_id ? $booking->vehicle?->registration_number : null,
                'amount_due_idr' => $booking->payment_status === 'paid' ? 0 : (float) $booking->price,
            ] : ['booking_date' => $booking->booking_date?->format('Y-m-d'), 'passengers' => $booking->pax]),
            ...($conversation->channel === 'web' ? ['detail_url' => route($detailRoute, $booking->booking_code)] : ['booking_id' => $booking->booking_code]),
        ];
    }

    private function resolveLocation(?string $text, ?string $id, ChatConversation $conversation): array
    {
        if ($id !== null) {
            return Cache::get('chat:candidate:'.$conversation->id.':'.$id, ['error' => 'location_not_found']);
        }
        if (blank($text) || mb_strlen($text) > 100) {
            return ['error' => 'location_not_found'];
        }
        $suggestions = Cache::remember('chat:geocode:'.hash('sha256', mb_strtolower(trim($text))), 86400, fn (): array => $this->locations->search(Request::create('/', 'GET', ['q' => $text]))->getData(true)['suggestions']);
        if (! $suggestions) {
            return ['error' => 'location_not_found'];
        }
        $exact = collect($suggestions)->first(fn (array $entry): bool => mb_strtolower($entry['name']) === mb_strtolower(trim($text)));
        if ($exact || count($suggestions) === 1) {
            return $exact ?: $suggestions[0];
        }
        $candidates = [];
        foreach (array_slice($suggestions, 0, 3) as $entry) {
            $id = hash('sha256', json_encode($entry));
            Cache::put('chat:candidate:'.$conversation->id.':'.$id, $entry, 86400);
            $candidates[] = ['place_id' => $id, 'label' => $entry['name'].' - '.$entry['address']];
        }

        return ['candidates' => $candidates];
    }

    private function quote(array $input, ChatConversation $conversation): array
    {
        if (isset($input['passengers']) && ($input['passengers'] < 1 || $input['passengers'] > 50)) {
            return ['error' => 'invalid_passengers'];
        }
        $key = 'chat:quote:'.$conversation->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return ['error' => 'too_many_attempts'];
        }
        RateLimiter::hit($key, 3600);
        $missing = array_values(array_filter(['pickup', 'dropoff'], fn (string $side): bool => blank($input[$side] ?? null) && blank($input[$side.'_place_id'] ?? null)));
        if ($missing) {
            return ['error' => 'missing_location', 'sides' => $missing];
        }
        $pickup = $this->resolveLocation($input['pickup'] ?? null, $input['pickup_place_id'] ?? null, $conversation);
        $dropoff = $this->resolveLocation($input['dropoff'] ?? null, $input['dropoff_place_id'] ?? null, $conversation);
        if (isset($pickup['error']) || isset($dropoff['error'])) {
            return ['error' => 'location_not_found', 'side' => isset($pickup['error']) ? 'pickup' : 'dropoff'];
        }
        if (isset($pickup['candidates']) || isset($dropoff['candidates'])) {
            return ['status' => 'ambiguous', 'pickup_candidates' => $pickup['candidates'] ?? [], 'dropoff_candidates' => $dropoff['candidates'] ?? []];
        }
        try {
            $estimate = $this->pricing->estimate($pickup['lat'], $pickup['lng'], $dropoff['lat'], $dropoff['lng'], $input['passengers'] ?? null);
        } catch (ValidationException $exception) {
            return ['error' => 'outside_service_area', 'side' => isset($exception->errors()['dropoff_address']) ? 'dropoff' : 'pickup'];
        }
        $vehicles = VehicleCategory::query()->whereIn('id', $estimate['prices']->pluck('id'))->get()->keyBy('id');

        $fields = ['pickup' => $pickup['name'], 'pickup_lat' => $pickup['lat'], 'pickup_lng' => $pickup['lng'],
            'dropoff' => $dropoff['name'], 'dropoff_lat' => $dropoff['lat'], 'dropoff_lng' => $dropoff['lng'],
            'passengers' => $input['passengers'] ?? null];

        return ['status' => 'ok', 'booking_url' => $this->bookingUrl($conversation, $fields), 'pickup' => $pickup['name'], 'dropoff' => $dropoff['name'], 'distance_km' => $estimate['distance_km'], 'currency' => 'IDR', 'options' => $estimate['prices']->map(fn (array $price): array => [
            'vehicle_category_id' => $price['id'], 'name' => $vehicles[$price['id']]->title, 'max_passengers' => $vehicles[$price['id']]->passenger_capacity, 'price' => $this->pricing->priceForVehicle($estimate, $price['id']),
        ])->all(), 'note' => 'Final price is shown on the booking page.'];
    }

    private function bookingLink(array $input, ChatConversation $conversation): array
    {
        $query = [];
        $ignored = [];
        foreach (['pickup' => 'string|max:200', 'dropoff' => 'string|max:200', 'date' => 'date_format:Y-m-d|after_or_equal:'.now('Asia/Makassar')->toDateString(), 'time' => 'date_format:H:i', 'return_date' => 'date_format:Y-m-d|after_or_equal:'.now('Asia/Makassar')->toDateString(), 'return_time' => 'date_format:H:i', 'passengers' => 'integer|min:1|max:50', 'trip_type' => 'in:one_way,round_trip', 'vehicle_category_id' => 'integer|exists:vehicle_categories,id'] as $key => $rules) {
            if (! isset($input[$key])) {
                continue;
            }
            if (Validator::make([$key => $input[$key]], [$key => $rules])->passes()) {
                $query[$key] = $input[$key];
            } else {
                $ignored[] = $key;
            }
        }
        foreach (['pickup', 'dropoff'] as $side) {
            if (! isset($query[$side]) && ! isset($input[$side.'_place_id'])) {
                continue;
            }
            $location = $this->resolveLocation($query[$side] ?? null, $input[$side.'_place_id'] ?? null, $conversation);
            if (isset($location['name'], $location['lat'], $location['lng'])) {
                $query[$side] = $location['name'];
                $query[$side.'_lat'] = $location['lat'];
                $query[$side.'_lng'] = $location['lng'];
            } elseif (isset($input[$side.'_place_id'])) {
                $ignored[] = $side.'_place_id';
            }
        }

        return ['status' => 'ok', 'url' => $this->bookingUrl($conversation, $query), 'ignored_fields' => $ignored];
    }

    private function bookingUrl(ChatConversation $conversation, array $fields): string
    {
        return route('booking.airport-transfer', [
            'ref' => 'chat', 'c' => $conversation->id,
            'chat_signature' => hash_hmac('sha256', $conversation->id, (string) config('app.key')),
            ...$fields,
        ]);
    }

    private function requestHuman(array $input, ChatConversation $conversation): array
    {
        $summary = ChatAssistant::redact(mb_substr((string) ($input['summary'] ?? ''), 0, 1000));
        $reason = (string) ($input['reason'] ?? 'other');
        $online = Cache::has('chat:admin-online');
        $withinHours = $this->settings->withinHours();
        $changed = DB::transaction(function () use ($conversation, $summary, $reason, $online, $withinHours): bool {
            $changed = ChatConversation::query()->whereKey($conversation->id)->where('status', 'ai')->update([
                'status' => 'waiting_human', 'last_message_at' => now(), 'handover_at' => now(), 'handover_reason' => $reason, 'handover_summary' => $summary,
                'meta' => json_encode([...($conversation->meta ?? []), 'contact_requested' => ! $online || ! $withinHours, 'handover_timeout_notified' => ! $online || ! $withinHours]),
            ]);
            if ($changed) {
                $body = $conversation->locale === 'id' ? 'Menunggu tim Siwride.' : 'Waiting for the Siwride team.';
                if (! $online || ! $withinHours) {
                    $body = $conversation->locale === 'id' ? 'Tim kami belum tersedia. Silakan tinggalkan kontak Anda agar kami dapat menghubungi Anda.' : 'Our team is unavailable right now. Please leave your contact details so we can follow up.';
                }
                $conversation->messages()->create(['role' => 'system', 'body' => $body, 'in_api_history' => false]);
            }

            return (bool) $changed;
        });
        if ($changed && $this->settings->get('chat_notify_whatsapp_group')) {
            dispatch(fn () => $this->whatsapp->sendGroupMessage('Live chat assistance requested ('.$reason.'). '.$conversation->locale.' '.url('/admin/live-chat/'.$conversation->id)))->afterResponse();
        }
        $conversation->refresh();

        return ['status' => 'queued', 'team_online' => $online, 'within_hours' => $withinHours, 'business_hours' => $this->settings->get('chat_business_hours')];
    }
}
