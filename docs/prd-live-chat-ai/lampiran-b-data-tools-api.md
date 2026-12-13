# Lampiran B — Skema Data, Tool AI, dan Endpoint API

Kembali ke [PRD utama](PRD-Live-Chat-AI.md).

---

## B.1 Skema database

Buat dengan `php artisan make:migration --no-interaction`. Nama tabel mengikuti konvensi repo.

### `chat_conversations`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | ulid, PK | Dipakai di URL (tidak bisa ditebak). |
| `channel` | string(10) | `web` / `app` |
| `visitor_token_hash` | char(64), index | SHA-256 dari token pengunjung. |
| `customer_id` | FK `customers`, nullable, nullOnDelete | Diisi jika login. |
| `status` | string(20), index | `ai` / `waiting_human` / `human` / `closed` |
| `assigned_admin_id` | FK `users`, nullable, nullOnDelete | Admin yang ambil alih. |
| `locale` | string(5), nullable | `en` / `id` (bahasa terakhir pengunjung). |
| `last_page` | string(255), nullable | Path halaman terakhir. |
| `handover_reason` | string(50), nullable | Dari tool `request_human`. |
| `handover_summary` | text, nullable | Ringkasan dari AI untuk admin. |
| `handover_at` | timestamp, nullable | |
| `contact_name` / `contact_email` / `contact_whatsapp` | string, nullable | Dari form kontak (di luar jam kerja). |
| `ip_hash` | char(64), nullable | SHA-256(IP + app key). Untuk rate limit dan abuse. |
| `user_agent` | string(255), nullable | |
| `visitor_message_count` | unsignedSmallInteger, default 0 | Batas 40. |
| `total_cost_usd` | decimal(10,6), default 0 | |
| `last_message_at` | timestamp, index | |
| `closed_at` | timestamp, nullable | |
| `meta` | json, nullable | Contoh: `handover_timeout_notified`. |
| timestamps | | |

Index: `(status, last_message_at)`, `(visitor_token_hash, last_message_at)`.

### `chat_messages`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint, PK | Dipakai untuk polling `after`. |
| `conversation_id` | FK, cascadeOnDelete, index | |
| `role` | string(10) | `visitor` / `ai` / `admin` / `system` |
| `admin_id` | FK `users`, nullable | Untuk `role = admin`. |
| `body` | text | Teks yang ditampilkan (sudah disamarkan). Untuk `ai`: gabungan blok `text`. |
| `api_content` | json, nullable | Untuk `ai`: `content` mentah dari respons API (termasuk `thinking`, `tool_use`). Untuk `visitor`: pesan user yang dikirim ke API (blok konteks + teks). Untuk hasil tool: blok `tool_result`. Dipakai untuk menyusun ulang riwayat **tanpa diubah**. |
| `in_api_history` | boolean, default true | `false` untuk pesan selama Mode Manusia dan pesan `system` yang hanya untuk tampilan. |
| `tool_calls` | json, nullable | Ringkasan tool (nama, input, hasil, durasi) untuk tampilan admin. |
| `model` | string(50), nullable | |
| `input_tokens` / `cache_read_tokens` / `cache_write_tokens` / `output_tokens` | unsignedInteger, nullable | Total semua putaran tool untuk pesan ini. |
| `cost_usd` | decimal(10,6), nullable | |
| `latency_ms` | unsignedInteger, nullable | |
| `stop_reason` | string(20), nullable | |
| `rating` | tinyInteger, nullable | `1` 👍 / `-1` 👎 |
| `flagged_by_admin_id` | FK `users`, nullable | "Tandai salah". |
| `flag_note` | text, nullable | |
| `meta` | json, nullable | `context` (blok konteks), `link_clicked_at`, dll. |
| `created_at` | timestamp | |

Index: `(conversation_id, id)`.

### Biaya per pesan
Hitung dari `usage` respons (per putaran, lalu dijumlah):
```
cost = input_tokens        × harga_input
     + cache_read_tokens   × harga_cache_read
     + cache_write_tokens  × harga_cache_write
     + output_tokens       × harga_output
```
Simpan tabel harga per model di `config/services.php` (`services.anthropic.prices`). Nilai Opus 5.5 (Des 2026): input $4, output $20, cache read $0.20 per 1M token. Harga cache write: cek halaman pricing Anthropic (untuk TTL 5 menit ±1,25× harga input). **Cek ulang halaman pricing resmi sebelum launch.**

---

## B.2 Tool AI

Aturan umum:
- Semua tool memakai `strict: true`, `additionalProperties: false`, semua properti ada di `required`. Field opsional memakai tipe `["string", "null"]`.
- Urutan dan isi daftar tool **selalu sama** (untuk cache).
- Hasil tool berupa JSON ringkas. Error berupa `{"error": "<kode>", "message": "<singkat>"}` dengan `is_error: true`.
- Semua otorisasi di dalam eksekutor tool (`App\Services\Chat\ChatTools`).

### 1. `get_price_quote`
```json
{
  "name": "get_price_quote",
  "description": "Get Siwride transfer prices between two places in Bali for every available vehicle category. Use this for any price question. Returns candidates instead of prices when a place is ambiguous.",
  "strict": true,
  "input_schema": {
    "type": "object",
    "additionalProperties": false,
    "properties": {
      "pickup": { "type": "string", "description": "Pickup place as the visitor wrote it, e.g. 'Ngurah Rai Airport'." },
      "dropoff": { "type": "string", "description": "Drop-off place, e.g. hotel name and area." },
      "pickup_place_id": { "type": ["string", "null"], "description": "Candidate id chosen by the visitor from an earlier result, else null." },
      "dropoff_place_id": { "type": ["string", "null"], "description": "Candidate id chosen by the visitor from an earlier result, else null." },
      "passengers": { "type": ["integer", "null"], "description": "Number of passengers if known." }
    },
    "required": ["pickup", "dropoff", "pickup_place_id", "dropoff_place_id", "passengers"]
  }
}
```
Eksekusi:
1. Geocode `pickup` / `dropoff` memakai logika `LocationSearchController@search` / `@geocode` (`GeoService`). `*_place_id` dipakai jika ada.
2. Jika ada > 1 kandidat kuat → kembalikan `{"status":"ambiguous","pickup_candidates":[{"place_id","label"}...],"dropoff_candidates":[...]}` (maks 3 per sisi).
3. `CustomerTransferPricingService::estimate(lat, lng, lat, lng, passengers)`. `ValidationException` zona → `{"error":"outside_service_area","side":"pickup|dropoff"}`.
4. Untuk setiap `VehicleCategory` aktif yang muat jumlah penumpang: `priceForVehicle($estimate, $id)`.
5. Hasil:
```json
{
  "status": "ok",
  "pickup": "I Gusti Ngurah Rai International Airport",
  "dropoff": "Alaya Resort Ubud",
  "distance_km": 36.4,
  "currency": "IDR",
  "options": [
    { "vehicle_category_id": 1, "name": "Standard Car", "max_passengers": 4, "price": 350000 },
    { "vehicle_category_id": 2, "name": "Family Van", "max_passengers": 7, "price": 450000 }
  ],
  "display_currency_hint": { "code": "AUD", "approx_rate_note": "approximate" },
  "note": "Final price is shown on the booking page."
}
```
- Cache hasil geocode 24 jam (key: teks lokasi yang dinormalisasi) untuk menghemat panggilan geocoder.
- Batas: 10 panggilan per percakapan per jam (mencegah scraping harga).

### 2. `check_booking`
```json
{
  "name": "check_booking",
  "description": "Look up a Siwride booking for a guest. Requires the booking code and the email used when booking. The system verifies them; never assume a match.",
  "strict": true,
  "input_schema": {
    "type": "object",
    "additionalProperties": false,
    "properties": {
      "booking_code": { "type": "string" },
      "email": { "type": "string" }
    },
    "required": ["booking_code", "email"]
  }
}
```
Eksekusi:
1. Cek batas gagal (5 / 10 menit per percakapan dan per `ip_hash`, pakai `RateLimiter`). Lewat → `{"error":"too_many_attempts","retry_after_minutes":N}`.
2. `CustomerBookingAccess::find('booking', $code)`.
3. Bandingkan `strcasecmp(trim($booking->customer_email), trim($email)) === 0`. Gagal (termasuk booking tidak ada) → `{"error":"not_found_or_mismatch"}`. **Pesan sama** untuk "tidak ada" dan "email salah" (supaya kode booking tidak bisa ditebak).
4. Cocok + channel web → `CustomerBookingAccess::grant($request, $booking)`.
5. Hasil (field terbatas):
```json
{
  "status": "ok",
  "booking_code": "SWR-ABC123",
  "type": "airport_transfer",
  "trip": "one_way",
  "booking_status": "confirmed",
  "payment_status": "paid",
  "pickup_at": "2026-12-20 14:30 WITA",
  "pickup": "Ngurah Rai Airport",
  "dropoff": "Alaya Resort Ubud",
  "vehicle": "Family Van",
  "passengers": 5,
  "flight_number": "QZ7510",
  "driver_assigned": true,
  "driver_first_name": "Made",
  "vehicle_plate": "DK 1234 AB",
  "amount_due_idr": 0,
  "detail_url": "https://siwride.com/booking/SWR-ABC123"
}
```
- `driver_first_name` dan `vehicle_plate` menunggu keputusan §10 no. 3.
- **Tidak** dikembalikan: email, nomor telepon customer, nomor telepon driver, catatan internal, data pembayaran.
- Booking aktivitas / driver-service: menunggu keputusan §10 no. 6. Jika ya, `type` berbeda dan field disesuaikan.

### 3. `list_my_bookings`
```json
{
  "name": "list_my_bookings",
  "description": "List the logged-in customer's latest bookings. Returns not_logged_in for guests.",
  "strict": true,
  "input_schema": { "type": "object", "additionalProperties": false, "properties": {}, "required": [] }
}
```
Eksekusi: customer dari `$request->user('customer')` (web) atau token Sanctum (aplikasi). Tidak ada → `{"error":"not_logged_in"}`. Ada → 5 booking terbaru milik `customer_id` tersebut, field sama dengan `check_booking`.

### 4. `create_booking_link`
```json
{
  "name": "create_booking_link",
  "description": "Create a link to the Siwride booking page with the trip details filled in. Use it when the visitor wants to book.",
  "strict": true,
  "input_schema": {
    "type": "object",
    "additionalProperties": false,
    "properties": {
      "pickup_place_id": { "type": ["string", "null"] },
      "dropoff_place_id": { "type": ["string", "null"] },
      "pickup": { "type": ["string", "null"] },
      "dropoff": { "type": ["string", "null"] },
      "date": { "type": ["string", "null"], "description": "YYYY-MM-DD" },
      "time": { "type": ["string", "null"], "description": "HH:MM, 24h, Bali time" },
      "passengers": { "type": ["integer", "null"] },
      "trip_type": { "type": ["string", "null"], "enum": ["one_way", "round_trip", null] },
      "return_date": { "type": ["string", "null"] },
      "return_time": { "type": ["string", "null"] },
      "vehicle_category_id": { "type": ["integer", "null"] }
    },
    "required": ["pickup_place_id", "dropoff_place_id", "pickup", "dropoff", "date", "time", "passengers", "trip_type", "return_date", "return_time", "vehicle_category_id"]
  }
}
```
Eksekusi:
1. Validasi: tanggal tidak di masa lalu, format benar, `vehicle_category_id` ada dan aktif. Field tidak valid → diabaikan (bukan error), dan dilaporkan di `ignored_fields`.
2. Susun URL dengan `route('booking.airport-transfer', [...])`. Parameter yang dibaca `CustomerOrderController@index` saat ini termasuk `pickup`, `dropoff`, `date`, `time`, `passengers`, `trip_type`, `return_date`, `return_time`, `vehicle_category_id` — **tim cek ulang** apakah halaman butuh koordinat (lat/lng) dan nama parameter persisnya dari `BookingSearch.svelte`.
3. Tambah `ref=chat&c={conversation_id}` (jika §10 no. 8 disetujui).
4. Hasil: `{"status":"ok","url":"https://…","ignored_fields":[]}`.

### 5. `request_human`
```json
{
  "name": "request_human",
  "description": "Hand the conversation to the Siwride team. Use when the visitor asks for a person, is upset, reports a ride or driver problem, asks for a refund or a booking change, has a payment problem, or reports an emergency.",
  "strict": true,
  "input_schema": {
    "type": "object",
    "additionalProperties": false,
    "properties": {
      "reason": { "type": "string", "enum": ["visitor_request", "complaint", "refund_or_change", "payment_problem", "emergency", "cannot_answer", "other"] },
      "summary": { "type": "string", "description": "2-3 sentences for the team: what the visitor needs, booking code if known." }
    },
    "required": ["reason", "summary"]
  }
}
```
Eksekusi:
1. Jika fitur takeover (Fase 2) belum aktif → kembalikan `{"status":"unavailable","contact":{"whatsapp":"…","email":"…"}}` supaya AI memberi kontak.
2. Update atomik status → `waiting_human`, isi `handover_*`.
3. Notifikasi (§5.8 PRD) dengan `dispatch(...)->afterResponse()`.
4. Hasil: `{"status":"queued","team_online":true|false,"business_hours":"08:00–22:00 WITA","within_hours":true|false}`. AI memakai info ini untuk kalimat ke pengunjung. Widget menampilkan form kontak jika `team_online=false` atau `within_hours=false`.

---

## B.3 Endpoint website (`routes/web.php`)

Middleware: `web` (session + CSRF), `throttle:chat`. Header wajib `X-Chat-Visitor` (token mentah; server hash).

| Method | Path | Nama route | Fungsi |
|---|---|---|---|
| GET | `/chat/config` | `chat.config` | Status fitur, salam, pertanyaan cepat, bahasa, jam kerja. Ringan, bisa di-cache 60 detik. |
| POST | `/chat/messages` | `chat.messages.store` | Kirim pesan pengunjung. Body: `{conversation_id?: string, body: string, page: string, locale_hint?: "en"\|"id", recaptcha_token?: string}`. Respons: `{conversation: {...}, messages: [...pesan baru...]}`. |
| GET | `/chat/conversations/{conversation}` | `chat.conversations.show` | Polling. Query `after` (id pesan terakhir). Respons: `{conversation: {id,status,assigned_admin_name}, messages: [...]}`. Di sini juga timeout handover lazy dijalankan. |
| POST | `/chat/conversations/{conversation}/contact` | `chat.conversations.contact` | Form kontak: `{name, email?, whatsapp?}` (minimal satu dari email / whatsapp). |
| POST | `/chat/messages/{message}/rating` | `chat.messages.rating` | `{rating: 1\|-1}`. |
| POST | `/chat/messages/{message}/link-click` | `chat.messages.link-click` | Catat klik link booking. |
| POST | `/chat/conversations/{conversation}/close` | `chat.conversations.close` | Pengunjung menutup / mulai baru. |

Otorisasi: setiap endpoint dengan `{conversation}` / `{message}` memeriksa `hash(X-Chat-Visitor) === visitor_token_hash`. Tidak cocok → 404 (bukan 403).

Bentuk pesan di respons (sama untuk web dan aplikasi):
```json
{
  "id": 1234,
  "role": "ai",
  "body": "The Family Van costs IDR 450,000 …",
  "links": [{ "label": "Book this ride", "url": "https://…/booking/airport-transfer?…", "kind": "booking" }],
  "sender_name": null,
  "created_at": "2026-12-13T06:05:12Z",
  "can_rate": true
}
```
`links` diambil backend dari hasil tool di pesan ini, bukan dari parsing teks AI.

Frontend memakai Wayfinder (`@/routes/chat` / `@/actions/...`), bukan URL hardcode.

## B.4 Endpoint aplikasi (`routes/api.php`)

Prefix sama dengan API customer yang ada (`/api/v1/customer/...`). Middleware: `throttle:chat`, auth Sanctum **opsional** (tamu boleh; jika header `Authorization` ada dan valid, customer terbaca). Endpoint dan body sama dengan B.3 tanpa CSRF:

| Method | Path |
|---|---|
| GET | `/api/v1/customer/chat/config` |
| POST | `/api/v1/customer/chat/messages` |
| GET | `/api/v1/customer/chat/conversations/{conversation}` |
| POST | `/api/v1/customer/chat/conversations/{conversation}/contact` |
| POST | `/api/v1/customer/chat/messages/{message}/rating` |
| POST | `/api/v1/customer/chat/messages/{message}/link-click` |
| POST | `/api/v1/customer/chat/conversations/{conversation}/close` |

Catatan aplikasi: `CustomerBookingAccess::grant` berbasis session, jadi tidak berlaku di aplikasi. `detail_url` di aplikasi diganti ID booking untuk membuka layar native.

## B.5 Endpoint admin

Di grup `['auth', AdminMiddleware::class]` yang sudah ada.

| Method | Path | Fungsi |
|---|---|---|
| GET | `/admin/live-chat` | Inertia page: daftar + dashboard kecil. Prop daftar dipakai `usePoll(5000)`. |
| GET | `/admin/live-chat/{conversation}` | Inertia page: detail percakapan. `usePoll(3000)` dengan prop `only: ['messages','conversation']`. |
| POST | `/admin/live-chat/{conversation}/take-over` | Ambil alih (update atomik). Body `{force?: bool}` untuk ambil dari admin lain. |
| POST | `/admin/live-chat/{conversation}/messages` | Balasan admin `{body}`. Hanya admin yang ditugaskan dan status `human`. |
| POST | `/admin/live-chat/{conversation}/return-to-ai` | Kembalikan ke AI. |
| POST | `/admin/live-chat/{conversation}/close` | Tutup. |
| POST | `/admin/live-chat/messages/{message}/flag` | Tandai jawaban AI salah `{note}`. |
| GET / PUT | `/admin/live-chat/settings` | Setting (EPIC G). |
| GET | `/admin/live-chat/knowledge-preview` | Teks knowledge + perkiraan token (`messages->countTokens` boleh dipakai, opsional). |

Update atomik ambil alih (contoh):
```php
$updated = ChatConversation::query()
    ->whereKey($conversation->id)
    ->where(fn ($q) => $q->where('status', '!=', 'human')->orWhere('assigned_admin_id', $admin->id))
    ->update(['status' => 'human', 'assigned_admin_id' => $admin->id]);
// $updated === 0 → admin lain sudah ambil alih → tampilkan konfirmasi force.
```

---

## B.6 Contoh pemanggilan API (PHP SDK)

Bentuk ini dari dokumentasi SDK PHP resmi (`anthropic-ai/sdk`). Argumen tingkat atas camelCase; key array tool camelCase (`inputSchema`, `toolUseID`). Hal yang **belum** ada di dokumentasi SDK PHP dan harus dicek tim di repo SDK resmi sebelum ditulis: key `strict` di definisi tool, parameter `fallbacks` + beta header, dan cara serialisasi `$response->content` ke JSON untuk kolom `api_content`.

```php
use Anthropic\Client;
use Anthropic\Messages\ToolUseBlock;

$client = app(Client::class); // di-bind di AppServiceProvider dengan services.anthropic.key

$response = $client->messages->create(
    model: $settings->model,                 // 'claude-opus-5-5'
    maxTokens: 4096,
    outputConfig: ['effort' => $settings->effort],   // 'low'
    cacheControl: ['type' => 'ephemeral'],   // auto-cache prefix + riwayat
    system: [
        ['type' => 'text', 'text' => $instructions],
        ['type' => 'text', 'text' => $knowledge],
    ],
    tools: $tools,                           // urutan tetap
    messages: $history,                      // riwayat append-only + pesan user baru
);

$rounds = 0;
while ($response->stopReason === 'tool_use' && $rounds++ < 4) {
    $toolResults = [];
    foreach ($response->content as $block) {
        if ($block instanceof ToolUseBlock) {
            $result = $chatTools->run($block->name, $block->input, $conversation, $request);
            $toolResults[] = [
                'type' => 'tool_result',
                'toolUseID' => $block->id,
                'content' => json_encode($result['data']),
                'isError' => $result['is_error'],
            ];
        }
    }
    $history[] = ['role' => 'assistant', 'content' => $response->content]; // simpan apa adanya
    $history[] = ['role' => 'user', 'content' => $toolResults];            // semua hasil dalam SATU pesan

    $response = $client->messages->create(/* argumen sama, messages: $history */);
}

// Periksa stopReason: 'end_turn' | 'refusal' | 'max_tokens' (lihat PRD §5.4)
// Usage: $response->usage->inputTokens, ->outputTokens,
//        ->cacheReadInputTokens, ->cacheCreationInputTokens
```

Penanganan error: tangkap kelas error SDK dari yang paling spesifik (rate limit, error status API, koneksi). Jangan cocokkan teks pesan error. Daftar kelas: dokumentasi error SDK PHP.

---

## B.7 Struktur kode usulan

```
app/Http/Controllers/ChatController.php                     (web)
app/Http/Controllers/Api/Customer/ChatController.php        (aplikasi)
app/Http/Controllers/Admin/LiveChatController.php
app/Http/Controllers/Admin/LiveChatSettingController.php
app/Http/Requests/StoreChatMessageRequest.php
app/Models/ChatConversation.php
app/Models/ChatMessage.php
app/Services/Chat/ChatAssistant.php        (loop, riwayat, biaya, status)
app/Services/Chat/ChatTools.php            (5 tool + otorisasi)
app/Services/Chat/KnowledgeBuilder.php     (teks knowledge + cache versi)
app/Services/Chat/ChatSettings.php         (baca setting chat_*)
resources/js/components/Chat/ChatWidget.svelte
resources/js/components/Chat/ChatMessage.svelte
resources/js/pages/Admin/LiveChat/Index.svelte
resources/js/pages/Admin/LiveChat/Show.svelte
resources/js/pages/Admin/LiveChat/Settings.svelte
database/factories/ChatConversationFactory.php
database/factories/ChatMessageFactory.php
tests/Feature/Chat/*.php
```
Ikuti struktur dan gaya file sejenis yang sudah ada. Jangan buat interface untuk satu implementasi; untuk test cukup ganti binding `Anthropic\Client` di container.
