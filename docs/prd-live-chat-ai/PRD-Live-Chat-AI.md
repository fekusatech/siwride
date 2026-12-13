# PRD: Siwride Live Chat AI (Asisten AI + Ambil Alih Admin)

**Produk**: SIWRide — Airport Transfer & Private Ride Platform
**Versi PRD**: 0.1
**Status**: Draft — siap diserahkan ke tim. Keputusan yang masih terbuka ada di §10.
**Tanggal**: 13 Desember 2026
**Lampiran**:
- [Lampiran A — Draft system prompt](lampiran-a-system-prompt.md)
- [Lampiran B — Skema data, tool AI, dan endpoint API](lampiran-b-data-tools-api.md)
- [Lampiran C — Skenario uji dan eval set](lampiran-c-skenario-uji.md)

---

## 1. Ringkasan

### 1.1 Latar Belakang
Pengunjung situs Siwride (kebanyakan turis asing dan domestik) sering punya pertanyaan sebelum booking: harga ke hotel tertentu, kapasitas mobil, cara bayar, kebijakan batal, area layanan. Saat ini jawaban hanya ada di halaman FAQ, Terms, dan Contact, atau lewat WhatsApp manual. Pertanyaan di luar jam kerja tidak terjawab, dan sebagian pengunjung pergi sebelum booking.

Fitur ini menambah **live chat** di situs dan di aplikasi customer. **AI menjawab lebih dulu**. Admin Siwride dapat **mengambil alih** percakapan kapan saja, lalu mengembalikannya ke AI.

### 1.2 Tujuan
1. Menjawab pertanyaan pengunjung tentang Siwride 24/7, dalam bahasa Inggris dan Indonesia.
2. Memberi **estimasi harga** yang sama persis dengan harga di halaman booking.
3. Membantu customer **cek status booking** dengan aman (kode booking + email).
4. Mengarahkan pengunjung ke **halaman booking yang sudah terisi** (rute, tanggal, penumpang).
5. Memberi admin **inbox live chat** untuk mengambil alih percakapan secara real time.
6. Mengurangi beban WhatsApp manual dan menaikkan konversi booking.

### 1.3 Non-Goals (di luar lingkup PRD ini)
- AI **tidak** membuat, mengubah, membatalkan, atau me-refund booking. AI hanya memberi link ke halaman yang sudah ada.
- AI **tidak** menerima pembayaran dan tidak meminta data kartu.
- AI **tidak** menjawab topik umum di luar Siwride (contoh: tugas sekolah, coding, politik). AI menolak dengan sopan dan kembali ke topik Siwride.
- Tidak ada chat **driver ↔ customer** di PRD ini.
- Tidak ada voice / telepon.
- Tidak ada WebSocket server (Reverb / Pusher) di fase awal. Lihat §5.6.
- Tidak ada bahasa selain Inggris dan Indonesia.

### 1.4 Keputusan yang sudah diambil (dari product owner, 13 Des 2026)
| Topik | Keputusan |
|---|---|
| Serah ke manusia | **AI + admin takeover**: admin punya inbox live chat di panel admin, bisa ambil alih dan kembalikan ke AI. |
| Kemampuan AI | **Semua**: jawab info situs, estimasi harga, cek booking, buat link booking. |
| Channel | **Website + aplikasi customer (Flutter)**, satu backend. |
| Bahasa | **Inggris + Indonesia**. Bahasa lain dibalas dalam bahasa Inggris. |

### 1.5 Istilah
| Istilah | Arti |
|---|---|
| Pengunjung | Orang yang membuka chat. Bisa tamu (belum login) atau customer yang login. |
| Percakapan | Satu sesi chat. Tabel `chat_conversations`. |
| Mode AI | AI membalas pesan pengunjung secara otomatis. |
| Mode Menunggu | Pengunjung atau AI minta manusia. AI berhenti membalas. Admin belum ambil alih. |
| Mode Manusia | Seorang admin sudah ambil alih. Hanya admin yang membalas. |
| Handover | Perpindahan dari Mode AI ke Mode Menunggu. |
| Takeover | Admin mengambil alih percakapan (Mode Manusia). |
| Tool | Fungsi backend yang AI boleh panggil (contoh: `get_price_quote`). Detail di Lampiran B. |
| Knowledge | Isi situs yang AI baca: FAQ, Terms, Privacy, layanan, kendaraan, kontak. |

---

## 2. Persona

| Persona | Kebutuhan | Catatan |
|---|---|---|
| **Turis asing (tamu)** | "Berapa harga dari bandara ke Ubud untuk 5 orang?", "Apakah driver menunggu kalau pesawat delay?" | Bahasa Inggris. Mobile. Sering di luar jam kerja WITA. |
| **Turis domestik (tamu)** | Sama, dalam bahasa Indonesia. | Sering tanya cara bayar. |
| **Customer yang sudah booking** | "Booking saya sudah dikonfirmasi?", "Siapa driver saya?" | Punya kode booking dan email. Bisa login atau tamu. |
| **Customer di aplikasi** | Sama seperti di atas, dari aplikasi Flutter. | Login dengan bearer token, atau tamu. |
| **Admin / CS Siwride** | Melihat semua percakapan, ambil alih saat perlu, membalas cepat. | Memakai panel admin di desktop. Kadang di HP. |
| **Owner / Ops** | Mengontrol biaya AI, melihat performa, mematikan fitur saat darurat. | Memakai halaman setting admin. |

---

## 3. Alur

### 3.1 Alur besar
```
Pengunjung buka chat
      │
      ▼
[Mode AI] ── AI menjawab (knowledge / harga / cek booking / link booking)
      │
      ├── selesai → percakapan tidak aktif → ditutup otomatis (lazy, §5.7)
      │
      └── pengunjung minta manusia / AI tidak bisa bantu
                │
                ▼
         [Mode Menunggu] ── notifikasi ke admin (inbox + grup WhatsApp)
                │
                ├── admin ambil alih ──► [Mode Manusia] ── admin membalas
                │                              │
                │                              ├── admin "Kembalikan ke AI" ──► [Mode AI]
                │                              └── admin "Tutup" ──► [Ditutup]
                │
                └── tidak ada admin dalam N menit / di luar jam kerja
                         │
                         ▼
                 AI minta email/WhatsApp pengunjung → tim follow-up nanti
```
Admin juga boleh **ambil alih langsung** dari Mode AI tanpa handover (contoh: admin melihat AI salah jawab).

### 3.2 Alur pengunjung di website (tamu)
1. Pengunjung melihat tombol chat di pojok kanan bawah semua halaman publik.
2. Klik → panel chat terbuka. Panel menampilkan salam (EN atau ID, sesuai bahasa browser), pemberitahuan singkat ("Chat ini dijawab AI dan disimpan..."), dan 3–4 tombol pertanyaan cepat.
3. Pengunjung mengetik pesan → indikator "mengetik..." tampil → balasan AI tampil.
4. Jika AI memberi link booking, link tampil sebagai tombol "Book this ride".
5. Percakapan disimpan. Jika pengunjung reload atau pindah halaman dalam 24 jam, percakapan yang sama berlanjut.

### 3.3 Alur cek booking (tamu)
1. Pengunjung: "Check my booking SWR-ABC123".
2. AI meminta email yang dipakai saat booking (jika belum diberikan).
3. AI memanggil tool `check_booking(code, email)`. **Backend** memeriksa kecocokan kode + email (aturan yang sama dengan halaman booking access). AI tidak pernah memutuskan sendiri apakah pengunjung berhak.
4. Cocok → AI menjawab status. Di website, backend juga memberi akses sesi (`CustomerBookingAccess::grant`) supaya link "Lihat detail booking" langsung terbuka tanpa verifikasi ulang.
5. Tidak cocok → AI bilang data tidak cocok. Setelah 5 kali gagal dalam 10 menit, tool menolak sementara.

### 3.4 Alur customer yang login
- Website (guard `customer`) atau aplikasi (bearer token): AI boleh memanggil `list_my_bookings` tanpa email. Backend hanya mengembalikan booking milik customer tersebut.

### 3.5 Alur handover dan takeover
1. AI memanggil tool `request_human(reason, summary)` jika: pengunjung minta manusia, pengunjung marah, atau masalah di luar kemampuan AI (refund, komplain driver, ubah booking, masalah pembayaran, kecelakaan / darurat).
2. Status percakapan → `waiting_human`. AI mengirim pesan: "Saya hubungkan dengan tim kami..." Widget menampilkan banner "Menunggu tim Siwride".
3. Admin menerima notifikasi (§5.8). Admin klik **Ambil alih** → status `human`, `assigned_admin_id` diisi. Pengunjung melihat "Anda terhubung dengan {nama depan admin} dari tim Siwride".
4. Selama Mode Manusia, **AI tidak dipanggil sama sekali**.
5. Admin klik **Kembalikan ke AI** → status `ai`. AI menerima catatan bahwa manusia sudah menangani bagian sebelumnya (§5.4.5).
6. Admin klik **Tutup** → status `closed`. Pesan baru dari pengunjung membuka percakapan baru.

### 3.6 Di luar jam kerja / tidak ada admin
- Jam kerja admin diatur di setting (default 08:00–22:00 WITA).
- Saat handover di luar jam kerja, atau tidak ada admin yang membuka inbox: AI memberi tahu bahwa tim akan membalas di jam kerja, dan widget menampilkan form kecil (nama, email atau nomor WhatsApp). Data disimpan di percakapan.
- Jika status `waiting_human` lebih dari **5 menit** (setting) tanpa takeover, saat polling berikutnya backend menambah pesan sistem yang sama dan menampilkan form kontak. Tidak perlu cron (§5.7).

---

## 4. User Stories & Acceptance Criteria

### EPIC A — Widget chat website
**A1.** Sebagai pengunjung, saya melihat tombol chat di semua halaman publik.
- AC: Tombol tampil di semua halaman yang memakai `resources/js/components/Template/Footer.svelte`. Tidak tampil di panel admin, driver, atau partner.
- AC: Tombol tidak menutupi tombol penting (contoh: tombol "Pay" di checkout di mobile). Di checkout, posisi tombol naik di atas sticky bar.
- AC: Jika fitur dimatikan di setting, tombol tidak tampil.

**A2.** Sebagai pengunjung, saya bisa mengirim pesan dan melihat balasan.
- AC: Maksimal 1000 karakter per pesan. Counter tampil setelah 800 karakter.
- AC: Tombol kirim nonaktif saat menunggu balasan. Indikator "mengetik..." tampil.
- AC: Balasan dirender sebagai teks dengan Markdown terbatas (tebal, list, link). **Tidak ada HTML mentah** (`{@html}` dilarang).
- AC: Link hanya bisa diklik jika domain-nya domain Siwride sendiri atau `wa.me` ke nomor `company_phone`. Link lain tampil sebagai teks biasa.
- AC: Jika request gagal, pesan error ramah tampil dengan tombol "Coba lagi" dan link ke halaman Contact.

**A3.** Sebagai pengunjung, percakapan saya tidak hilang saat pindah halaman.
- AC: Token pengunjung acak disimpan di `localStorage`. Percakapan aktif < 24 jam dilanjutkan.
- AC: Tombol "Mulai chat baru" ada di menu panel.

**A4.** Sebagai pengunjung, saya bisa memberi nilai pada jawaban AI.
- AC: Setiap balasan AI punya tombol 👍 / 👎. Nilai disimpan di `chat_messages.rating`.

**A5.** Aksesibilitas dan mobile.
- AC: Panel chat full-screen di layar < 640px. Bisa ditutup dengan tombol dan tombol Esc.
- AC: Fokus keyboard pindah ke input saat panel terbuka. Pesan baru diumumkan dengan `aria-live="polite"`.
- AC: Kontras teks memenuhi WCAG AA.

### EPIC B — AI menjawab pertanyaan tentang Siwride
**B1.** Sebagai pengunjung, saya mendapat jawaban yang benar sesuai isi situs.
- AC: AI menjawab dari knowledge (§5.3). Jika info tidak ada di knowledge, AI **tidak menebak**: AI bilang tidak tahu dan menawarkan sambung ke tim.
- AC: AI tidak menyebut nama penyedia pembayaran (sesuai keputusan commit 5957efe). AI cukup bilang "halaman pembayaran aman kami".
- AC: AI tidak mengarang harga. Harga hanya dari tool `get_price_quote`.
- AC: AI tidak menjanjikan hal di luar Terms (contoh: refund penuh, gratis waktu tunggu tanpa batas).

**B2.** Bahasa.
- AC: Pengunjung menulis bahasa Indonesia → AI menjawab bahasa Indonesia. Bahasa Inggris → bahasa Inggris. Bahasa lain → bahasa Inggris, dengan satu kalimat bahwa AI hanya mendukung EN/ID.
- AC: Jika pengunjung ganti bahasa di tengah percakapan, AI ikut ganti.

**B3.** Topik di luar Siwride.
- AC: AI menolak dengan sopan dan menawarkan bantuan terkait perjalanan Siwride. Info wisata Bali yang ringan dan terkait perjalanan (contoh: "berapa lama dari bandara ke Ubud?") boleh dijawab.

### EPIC C — Estimasi harga
**C1.** Sebagai pengunjung, saya bisa tanya harga untuk rute tertentu.
- AC: AI memanggil `get_price_quote`. Backend memakai `CustomerTransferPricingService::estimate()` dan `priceForVehicle()` — **logika yang sama** dengan halaman booking. Tidak ada rumus harga baru.
- AC: Lokasi berupa teks (contoh: "Ngurah Rai Airport", "Alaya Ubud") di-geocode di backend memakai logika `LocationSearchController` / `GeoService`.
- AC: Jika lokasi ambigu, tool mengembalikan maksimal 3 kandidat. AI bertanya ke pengunjung pilih yang mana.
- AC: Jika lokasi di luar zona layanan, AI menjelaskan dan memberi link halaman Area Coverage.
- AC: Harga ditampilkan dalam IDR. Jika pengunjung memakai mata uang tampilan lain di situs, AI boleh menambah perkiraan dalam mata uang itu dengan label "perkiraan" (memakai `DisplayCurrency`).
- AC: AI selalu menambah kalimat bahwa harga final tampil di halaman booking.

### EPIC D — Cek status booking
**D1.** Sebagai tamu, saya bisa cek booking dengan kode + email.
- AC: Pemeriksaan di backend memakai `CustomerBookingAccess::find()` dan perbandingan email `strcasecmp(trim(...))` yang sama dengan `CustomerBookingAccessController`.
- AC: Batas gagal: 5 kali per percakapan dan per IP dalam 10 menit. Setelah itu tool mengembalikan error `too_many_attempts`.
- AC: Data yang dikembalikan ke AI terbatas (daftar di Lampiran B §B.2). Tidak ada nomor telepon customer, alamat email lengkap, atau data pembayaran.
- AC: Di website, setelah cocok, backend memanggil `CustomerBookingAccess::grant($request, $booking)`.
- AC: Booking milik customer lain **tidak pernah** bocor, walaupun pengunjung mencoba prompt injection (lihat Lampiran C, red-team).

**D2.** Sebagai customer yang login, saya bisa tanya "booking saya" tanpa email.
- AC: Tool `list_my_bookings` mengembalikan maksimal 5 booking terbaru milik customer yang login. Jika tidak login, tool mengembalikan `not_logged_in` dan AI meminta kode + email.

### EPIC E — Link booking
**E1.** Sebagai pengunjung, AI memberi saya link booking yang sudah terisi.
- AC: AI memanggil `create_booking_link`. URL dibuat **backend** dengan `route('booking.airport-transfer', [...])`. AI tidak pernah menulis URL booking sendiri.
- AC: Parameter yang diisi: rute, tanggal, jam, penumpang, jenis trip, tanggal/jam pulang, kategori kendaraan (jika dipilih). Tim harus memeriksa parameter persis yang dibaca `CustomerOrderController@index` dan `BookingSearch.svelte` (termasuk apakah lat/lng wajib).
- AC: Klik link dicatat (`chat_messages.meta.link_clicked_at`) untuk mengukur konversi.
- AC: AI tidak membuat booking, tidak menyimpan order, dan tidak menyentuh pembayaran.

### EPIC F — Inbox admin dan takeover
**F1.** Sebagai admin, saya melihat daftar percakapan.
- AC: Halaman baru `/admin/live-chat` di `AdminLayout`. Menu baru "Live Chat" di `resources/js/components/Admin/Sidebar.svelte` dengan badge jumlah `waiting_human`.
- AC: Filter: status (ai / waiting_human / human / closed), channel (web / app), tanggal, pencarian teks (isi pesan, kode booking, email kontak).
- AC: Urutan default: `waiting_human` paling atas, lalu `last_message_at` terbaru.
- AC: Daftar diperbarui otomatis tiap 5 detik (Inertia `usePoll`).

**F2.** Sebagai admin, saya bisa membuka satu percakapan.
- AC: Menampilkan semua pesan (pengunjung, AI, admin, sistem), waktu, channel, bahasa, halaman terakhir pengunjung, customer (jika login), kontak (jika diisi), dan ringkasan handover dari AI.
- AC: Pemanggilan tool AI tampil sebagai baris kecil yang bisa dibuka (nama tool, input, hasil) untuk debugging.
- AC: Pesan baru tampil otomatis (polling 3 detik saat halaman terbuka).

**F3.** Sebagai admin, saya bisa ambil alih, membalas, kembalikan ke AI, dan menutup.
- AC: Tombol **Ambil alih** tersedia di status `ai` dan `waiting_human`. Jika admin lain sudah ambil alih, tombol menampilkan nama admin itu dan meminta konfirmasi "Ambil dari {nama}?".
- AC: Ambil alih memakai update atomik (`where status != 'human' or assigned_admin_id = ...`) supaya dua admin tidak ambil alih bersamaan tanpa sadar.
- AC: Kotak balasan hanya aktif di status `human` untuk admin yang ditugaskan.
- AC: **Kembalikan ke AI** dan **Tutup** tersedia untuk admin yang ditugaskan.
- AC: Semua aksi dicatat sebagai pesan `system` (contoh: "{nama admin} mengambil alih", "Dikembalikan ke AI").
- AC: Pengunjung tidak pernah melihat nama lengkap atau email admin. Hanya nama depan (field baru opsional `display_name`, fallback nama depan `users.name`).

**F4.** Sebagai admin, saya bisa memakai balasan cepat.
- AC: Daftar template balasan (EN/ID) disimpan di setting `chat_quick_replies`. Admin klik → teks masuk ke kotak balasan.
- *Prioritas rendah. Boleh dipindah ke fase berikutnya.*

**F5.** Sebagai admin, saya bisa menandai jawaban AI yang salah.
- AC: Tombol "Tandai salah" di pesan AI + catatan. Dipakai untuk memperbaiki knowledge dan eval set (Lampiran C).

### EPIC G — Setting dan knowledge (admin)
**G1.** Halaman setting baru `/admin/live-chat/settings` (atau tab di Frontend Settings).
| Setting | Default | Catatan |
|---|---|---|
| `chat_enabled` | false | Kill switch utama. |
| `chat_web_enabled` / `chat_app_enabled` | true / true | Per channel. |
| `chat_ai_enabled` | true | Jika false: chat hanya ke manusia (semua pesan langsung `waiting_human`). |
| `chat_model` | `claude-opus-5-5` | Lihat §5.2. |
| `chat_effort` | `low` | `low` / `medium` / `high`. |
| `chat_daily_budget_usd` | 10 | Batas biaya harian (§5.10). |
| `chat_business_hours` | 08:00–22:00 WITA, setiap hari | Untuk pesan di luar jam kerja. |
| `chat_handover_timeout_min` | 5 | Lama tunggu sebelum minta kontak. |
| `chat_welcome_en` / `chat_welcome_id` | teks default | Salam pembuka. |
| `chat_quick_questions` | 4 pertanyaan EN + ID | Tombol cepat di panel. |
| `chat_extra_instructions` | kosong | Catatan admin untuk AI (promo minggu ini, jalan ditutup, dsb). Maks 3000 karakter. |
| `chat_notify_whatsapp_group` | true | Kirim notifikasi handover ke grup WhatsApp admin. |
| `chat_retention_days` | 180 | Lama simpan percakapan (§5.9). |

- AC: API key **tidak** disimpan di tabel settings. Key hanya di `.env` (`ANTHROPIC_API_KEY`).
- AC: Perubahan FAQ, Terms, Privacy, layanan, kendaraan, atau `chat_extra_instructions` langsung dipakai AI di pesan berikutnya (cache knowledge di-reset, §5.3).

**G2.** Pratinjau knowledge.
- AC: Admin bisa melihat teks knowledge lengkap yang dikirim ke AI (read-only), plus perkiraan jumlah token. Membantu admin paham kenapa AI menjawab begitu.

### EPIC H — Aplikasi customer (Flutter)
**H1.** Sebagai pengguna aplikasi, saya bisa chat dari aplikasi.
- AC: Menu "Chat with us" di aplikasi (lokasi menu diputuskan tim mobile). Layar chat memakai API yang sama (Lampiran B §B.4).
- AC: Tamu boleh chat (token pengunjung disimpan di secure storage). Jika login, kirim bearer token yang sudah ada → `list_my_bookings` tersedia.
- AC: Link booking dari AI membuka layar booking native jika parameter bisa dipetakan; jika tidak, buka web view / browser.
- AC: Polling 3 detik hanya saat layar chat terbuka dan status `waiting_human` / `human`.
- AC: Tidak ada push notification di fase ini (lihat §10).

### EPIC I — Keamanan, privasi, batas pemakaian
Detail teknis di §5.9 dan §5.10.
- AC: Rate limit per pengunjung dan per IP (§5.10).
- AC: Nomor kartu (pola 13–19 digit dengan cek Luhn) di pesan pengunjung disamarkan **sebelum** disimpan dan sebelum dikirim ke AI.
- AC: Prompt injection tidak bisa membuat AI membuka data booking orang lain, mengubah data, atau membocorkan system prompt / setting internal (diuji di Lampiran C).
- AC: Halaman Privacy diperbarui: chat diproses AI pihak ketiga (Anthropic) dan disimpan N hari.

### EPIC J — Monitoring
- AC: Setiap panggilan API mencatat token input, token cache read, token cache write, token output, biaya (USD), durasi, model, stop reason.
- AC: Dashboard kecil di halaman Live Chat: jumlah percakapan hari ini / 7 hari, % selesai tanpa manusia, % handover, rating 👍/👎, biaya hari ini / bulan ini, rata-rata waktu balas AI, error.

---

## 5. Spesifikasi Teknis

### 5.1 Arsitektur
```
Website (Svelte widget)         Aplikasi (Flutter)
   │ POST /chat/messages            │ POST /api/v1/customer/chat/messages
   │ GET  /chat/conversations/{id}  │ GET  /api/v1/customer/chat/conversations/{id}
   ▼                                ▼
 ChatController (web, session+CSRF)   Api\Customer\ChatController (sanctum opsional)
                 \                  /
                  ▼                ▼
              App\Services\Chat\ChatAssistant   ← satu service untuk kedua channel
                 │  ├─ KnowledgeBuilder    (teks knowledge dari SiteSettings + DB, di-cache)
                 │  ├─ ChatTools           (eksekusi tool, otorisasi di sini)
                 │  └─ Anthropic SDK Client (di-bind di container)
                 ▼
             Claude API (Messages API)

Admin (Inertia) ── Admin\LiveChatController ── tabel chat_* ── polling
```
- **Satu service** (`ChatAssistant`) untuk web dan aplikasi. Controller hanya validasi input dan identitas pengunjung.
- **Pemanggilan AI sinkron di dalam request**. Server produksi tidak punya queue worker (lihat §5.6).

### 5.2 Model dan konfigurasi API
| Item | Nilai | Alasan |
|---|---|---|
| Model | `claude-opus-5-5` | Model default saat ini. Harga $4 / 1M token input, $20 / 1M token output, cache read $0.20 / 1M. Disimpan di setting `chat_model` supaya bisa diganti tanpa deploy. |
| Effort | `low` (via `output_config.effort`) | Chat pendek. Default model ini `medium`, jadi **wajib diset eksplisit**. Naikkan ke `medium` hanya jika eval (Lampiran C) menunjukkan kualitas kurang. |
| Thinking | **Jangan kirim parameter `thinking`** | Di Opus 5.5 thinking selalu aktif (adaptive). `{type: "disabled"}` dan `budget_tokens` ditolak dengan error 400. |
| `max_tokens` | 4096 | Cukup untuk balasan pendek + thinking. |
| `tool_choice` | `auto` (default) | `any` / `tool` (paksa tool) ditolak dengan error 400 di model ini. Arahkan pemakaian tool lewat system prompt. |
| Tool | `strict: true` di semua tool | Input tool selalu sesuai skema. |
| Fallback refusal | Aktifkan `fallbacks: "default"` + beta header `server-side-fallback-2026-07-01` | Jika classifier keamanan menolak (`stop_reason: "refusal"`), API mencoba ulang di model fallback. Tim cek binding PHP-nya di contoh SDK resmi (belum ada di dokumentasi SDK PHP). |
| Streaming | Tidak di Fase 1 | Lihat §5.6. |
| Retry | Default SDK (2 kali) | Jangan buat loop retry sendiri. |
| Timeout | 45 detik per request API | Di atas itu tampilkan error ramah. |

**SDK**: paket resmi `anthropic-ai/sdk` untuk PHP (`composer require "anthropic-ai/sdk" "guzzlehttp/guzzle:^7"`). **Menambah dependency butuh persetujuan** (aturan repo). Argumen bernama memakai camelCase (`maxTokens`, `outputConfig`, `cacheControl`). Contoh pemanggilan di Lampiran B §B.5.

**Kenapa bukan Managed Agents**: kita butuh tool yang membaca database lokal, otorisasi per request, dan loop yang kita kontrol (logging, batas biaya, takeover). Messages API + loop tool manual lebih cocok dan tidak menambah biaya runtime sesi.

### 5.3 Knowledge dan prompt caching
**Pendekatan**: semua knowledge dimasukkan ke system prompt (bukan RAG / vector DB). Isi situs kecil (perkiraan 8–20 ribu token), jadi tidak perlu infrastruktur pencarian.

**Sumber knowledge** (dirangkai `KnowledgeBuilder`):
| Sumber | Asal data |
|---|---|
| Profil bisnis, kontak, sosial | `SiteSettings`: `business_name`, `company_phone`, `company_email`, `company_address`, `company_*` sosial |
| Layanan | `SiteSettings`: `our_services`, `services_title`, `services_subtitle` |
| FAQ | `SiteSettings`: `faq_items` (diatur di Admin → Frontend Settings) |
| Terms & Privacy | `SiteSettings`: `terms_content`, `privacy_content` (HTML diubah ke teks) |
| Area layanan & destinasi populer | `SiteSettings`: `coverage_area_title`, `popular_destinations`; nama zona dari tabel `zones` (nama saja, **bukan** rumus harga) |
| Kendaraan | `VehicleCategory` aktif: nama, kapasitas penumpang, bagasi, deskripsi |
| Extra booking | `BookingExtras::DEFAULTS` / setting `booking_extras` (nama + harga) |
| Keunggulan | `SiteSettings`: `why_choose_us_*` |
| Aktivitas / tur, ride sharing | Daftar aktivitas aktif dan kota ride sharing **jika tim konfirmasi ini publik dan ingin dijawab AI** |
| Promo aktif | Promo yang tampil di halaman Promos (judul, syarat, masa berlaku) |
| Catatan admin | Setting `chat_extra_instructions` |
| Halaman situs | Daftar URL resmi (FAQ, Contact, Area Coverage, Vehicles, Terms, Privacy, Booking) supaya AI hanya memberi link yang benar |

**Caching**:
- Urutan request: `tools` → `system` (instruksi + knowledge) → `messages`. Bagian `tools` dan `system` harus **byte-identik** antar request supaya cache kena.
- Pakai `cacheControl` tingkat atas (auto) supaya prefix + riwayat percakapan ikut di-cache tiap giliran.
- Teks knowledge di-cache di Laravel Cache dengan key versi (hash isi). Reset otomatis saat admin menyimpan Frontend Settings, kendaraan, promo, atau setting chat. **Jangan** taruh tanggal/jam, ID request, atau data pengunjung di system prompt — itu merusak cache.
- Daftar tool **selalu sama** untuk semua pengunjung (termasuk `list_my_bookings` untuk tamu; backend yang menolak). Daftar tool yang berubah-ubah juga merusak cache.
- Tanggal/jam WITA saat ini, halaman pengunjung, dan status login dikirim sebagai blok teks kecil di **pesan user** tiap giliran (format di Lampiran A §A.3).
- Cek di log: `cache_read_input_tokens` harus > 0 mulai pesan kedua. Jika selalu 0, ada yang merusak cache.
- TTL cache 5 menit (default). Situs dengan trafik rendah akan sering "cold start" (biaya tulis cache). Evaluasi TTL 1 jam setelah 2 minggu data (biaya tulis lebih mahal, lihat §5.11).

### 5.4 Loop percakapan (per pesan pengunjung)
```
1. Validasi input, rate limit, cek kill switch dan budget harian.
2. Cari/buat percakapan dari token pengunjung. Jika status = human atau waiting_human:
     simpan pesan, JANGAN panggil AI, kembalikan pesan baru. Selesai.
3. Samarkan nomor kartu. Simpan pesan pengunjung.
4. Susun messages[] dari riwayat (lihat 5.4.4) + pesan baru + blok konteks.
5. Panggil API. Selama stop_reason == "tool_use" (maks 4 putaran):
     - jalankan SEMUA tool_use di respons, validasi input dengan skema,
     - kirim SEMUA tool_result dalam SATU pesan user,
     - panggil API lagi.
6. Periksa stop_reason:
     end_turn   → simpan balasan.
     refusal    → balasan generik + tawarkan sambung ke tim.
     max_tokens → simpan apa adanya, log warning.
7. Simpan usage + biaya. Kembalikan pesan baru ke klien.
```

#### 5.4.1 Batas putaran tool
Maksimal 4 putaran tool per pesan. Jika lebih, hentikan, kirim balasan "Maaf, saya kesulitan. Mau saya sambungkan ke tim?" dan log.

#### 5.4.2 Kegagalan tool
Tool yang error mengembalikan `tool_result` dengan `is_error: true` dan pesan singkat (contoh: `location_not_found`). Jangan buang tool_result. Jangan kirim stack trace ke AI.

#### 5.4.3 Otorisasi
Semua aturan akses ada di **kode tool**, bukan di prompt. Contoh: `check_booking` sendiri yang mencocokkan email. `list_my_bookings` sendiri yang membaca customer dari request. Prompt hanya membantu AI memakai tool dengan benar.

#### 5.4.4 Riwayat percakapan (penting)
- Simpan `content` **mentah** dari setiap respons API (termasuk blok `thinking` dan `tool_use`) di `chat_messages.api_content` (JSON). Kirim ulang **tanpa diubah** di request berikutnya.
- Riwayat hanya **ditambah** (append-only). Jangan edit, ringkas, atau hapus pesan lama di riwayat yang dikirim ke API. Model ini memeriksa riwayat; edit di tengah bisa membuat blok thinking tidak valid atau error 400.
- Batas: jika percakapan > 40 pesan pengunjung, tutup percakapan dan minta pengunjung mulai baru (atau sambung ke tim). Percakapan chat CS biasanya jauh di bawah ini, jadi tidak perlu compaction.

#### 5.4.5 Kembali dari Mode Manusia
Saat admin klik **Kembalikan ke AI**:
- Pesan pengunjung dan admin selama Mode Manusia **tidak** pernah dikirim ke API saat itu.
- Pada pesan pengunjung berikutnya, backend menambah ke riwayat: (a) satu pesan `user` berisi transkrip bagian manusia (label jelas: "Transcript of messages handled by a human agent:"), lalu pesan pengunjung baru, dan (b) satu **pesan sistem di tengah percakapan** (`role: "system"`, didukung Opus 5.5) setelah pesan user itu: "A human agent handled the previous part of this conversation. Continue helping the visitor. Do not repeat what the agent already said."
- Tidak ada pesan lama yang diedit.

### 5.5 Identitas pengunjung
- Token acak 32 byte dibuat klien (web: `localStorage`, aplikasi: secure storage), dikirim di header `X-Chat-Visitor`. Database hanya menyimpan **hash SHA-256**.
- Web: endpoint di `routes/web.php` (pakai session + CSRF Inertia), supaya `CustomerBookingAccess::grant` dan guard `customer` bekerja.
- Aplikasi: endpoint di `routes/api.php` di bawah prefix customer. Bearer token opsional (tamu boleh).
- Jika pengunjung tamu login di tengah percakapan, percakapan dihubungkan ke `customer_id` pada pesan berikutnya.

### 5.6 Real-time tanpa WebSocket
Batasan server produksi (ssh-tiger): PHP 8.4, **tidak ada Node, tidak ada queue worker, tidak ada scheduler cron**. Maka:

| Kebutuhan | Solusi Fase 1–2 |
|---|---|
| Balasan AI | Request POST sinkron. Widget menampilkan "mengetik...". Perkiraan 3–10 detik (lebih lama jika ada tool). |
| Pesan admin ke pengunjung | Polling `GET .../conversations/{id}?after={last_message_id}` tiap 3 detik, **hanya** saat panel terbuka dan status `waiting_human`/`human`. Berhenti saat tab tersembunyi (`visibilitychange`). |
| Pesan pengunjung ke admin | Halaman admin polling tiap 3 detik (detail) dan 5 detik (daftar) dengan Inertia `usePoll`. |
| Notifikasi WhatsApp handover | `dispatch(...)->afterResponse()` — berjalan setelah respons terkirim, tanpa queue worker. Memakai `WhatsAppService::sendGroupMessage()`. |

**Streaming (Fase 3)**: Laravel 13 punya `response()->eventStream()` (sudah dicek di vendor). Risiko: setiap stream menahan satu worker PHP-FPM 5–20 detik. Sebelum aktif, cek `pm.max_children` di server dan header nginx `X-Accel-Buffering: no`. Jika tool `input` di-stream, set `eager_input_streaming: true` di definisi tool dan validasi input sebelum dijalankan.

**WebSocket (masa depan)**: Laravel Reverb butuh proses yang berjalan terus di server. Tidak mungkin di server sekarang. Pertimbangkan hanya jika volume chat tinggi dan polling membebani database.

### 5.7 Pekerjaan berkala tanpa cron
Tidak ada scheduler, jadi pakai evaluasi malas (lazy) saat ada request:
- **Timeout handover**: saat polling pengunjung, jika `waiting_human` > `chat_handover_timeout_min`, tambah pesan sistem + minta kontak (sekali saja, tandai di `meta`).
- **Tutup otomatis**: percakapan tanpa pesan > 24 jam dianggap `closed` saat dibaca (widget membuat percakapan baru).
- **Hapus data lama**: saat admin membuka inbox, hapus percakapan > `chat_retention_days` (batasi 500 baris per kali). Plus tombol manual di setting.
- **Kehadiran admin**: admin dianggap online jika halaman inbox polling dalam 60 detik terakhir (`Cache::put("chat_admin_seen:{id}", now(), 90)`).

### 5.8 Notifikasi ke admin
| Kejadian | Notifikasi |
|---|---|
| Handover (`waiting_human`) | Badge di sidebar admin + bunyi pendek di halaman inbox (jika terbuka) + pesan ke grup WhatsApp admin (jika `chat_notify_whatsapp_group`): ringkasan, bahasa, link ke percakapan admin. |
| Pesan baru pengunjung di Mode Manusia | Badge + bunyi di inbox. Tidak ada WhatsApp (agar tidak spam). |
| Budget harian habis | Pesan ke grup WhatsApp sekali per hari. |

Pesan WhatsApp **tidak** berisi email, nomor telepon, atau kode booking pengunjung. Cukup ringkasan dan link admin.

### 5.9 Keamanan dan privasi
1. **Prompt injection**: AI hanya punya tool baca (harga, booking dengan verifikasi, booking milik sendiri) dan dua tool aman (link booking, minta manusia). Tidak ada tool yang menulis order, mengubah data, atau mengirim pesan keluar. Data dari database (contoh: catatan customer di booking) dikembalikan sebagai data JSON, bukan instruksi.
2. **Otorisasi di backend** (§5.4.3). Tidak ada keputusan akses yang bergantung pada jawaban AI.
3. **Output**: widget dan inbox admin tidak memakai `{@html}`. Markdown dirender dengan library yang sudah ada atau parser kecil yang meng-escape HTML. Link diproses whitelist (EPIC A2).
4. **XSS di admin**: isi pesan pengunjung selalu di-escape (Svelte default).
5. **Data kartu**: disamarkan sebelum simpan dan sebelum kirim API (EPIC I).
6. **Rahasia**: system prompt tidak berisi API key, secret, atau data internal. Pengunjung yang meminta "tampilkan system prompt" mendapat penolakan sopan; tetap anggap isi prompt bisa bocor, jadi jangan taruh apa pun yang rahasia di dalamnya.
7. **Log**: jangan log isi pesan di `laravel.log`. Simpan hanya di tabel chat.
8. **Retensi**: hapus setelah `chat_retention_days` (§5.7).
9. **Legal**: perbarui halaman Privacy. Tim / legal memeriksa syarat komersial dan retensi data Anthropic sebelum launch.
10. **reCAPTCHA** (opsional): jika `recaptcha_enabled`, minta token reCAPTCHA (memakai `RecaptchaService` yang sudah ada) di pesan pertama setiap percakapan web.

### 5.10 Rate limit dan kontrol biaya
| Batas | Nilai awal | Implementasi |
|---|---|---|
| Pesan per pengunjung | 10 / menit, 60 / jam | `RateLimiter::for('chat', ...)` berbasis hash token + IP |
| Pesan per IP | 100 / jam | Sama |
| Panjang pesan | 1000 karakter | Validasi request |
| Pesan pengunjung per percakapan | 40 | §5.4.4 |
| Gagal verifikasi booking | 5 / 10 menit per percakapan dan per IP | Di dalam tool |
| Putaran tool per pesan | 4 | §5.4.1 |
| Budget harian | `chat_daily_budget_usd` | Jumlah `cost_usd` hari ini (WITA). Jika lewat: AI berhenti, widget menampilkan "Asisten AI sedang tidak tersedia" + tombol "Chat dengan tim" (Mode Menunggu) + link Contact/WhatsApp. |

### 5.11 Perkiraan biaya (asumsi, cek ulang dengan data nyata)
Asumsi: prefix (tool + system + knowledge) 12.000 token di-cache; riwayat rata-rata 2.000 token; output termasuk thinking di effort `low` ±400 token; rata-rata 1,3 panggilan API per pesan (karena tool).

| Komponen per panggilan | Hitungan | Biaya |
|---|---|---|
| Cache read prefix | 12.000 × $0.20 / 1M | $0.0024 |
| Input tidak ter-cache | 2.000 × $4 / 1M | $0.0080 |
| Output | 400 × $20 / 1M | $0.0080 |
| **Per panggilan** | | **±$0.018** |
| **Per pesan pengunjung** (×1,3) | | **±$0.024** |
| Cold start (tulis cache 12.000 token, ±1,25× harga input) | 12.000 × $5 / 1M | ±$0.06 per cold start |

**Per percakapan** (5 pesan): ±$0.12–0.20. **1.000 percakapan / bulan**: ±$120–200. Angka ini perkiraan; ukur dari kolom usage setelah 2 minggu, lalu sesuaikan effort, TTL cache, atau model. Pergantian ke model lebih murah adalah keputusan owner (§10), setelah eval membuktikan kualitas tetap.

### 5.12 Penanganan error
| Kondisi | Perilaku |
|---|---|
| API 429 / 5xx / timeout (setelah retry SDK) | Pesan ramah + tombol "Coba lagi" + "Chat dengan tim". Log dengan kelas error SDK yang spesifik. |
| `stop_reason: refusal` | Pesan generik sopan + tawarkan sambung ke tim. Log `stop_details.category`. |
| Kill switch / budget habis | Lihat §5.10. |
| Tool error | `is_error: true` ke AI; AI menjelaskan dengan sopan. |
| Database / server error | 500 standar Laravel, widget menampilkan error ramah. |

### 5.13 Konfigurasi
- `.env`: `ANTHROPIC_API_KEY`. Tambah ke `config/services.php` → `services.anthropic.key`. Bind `Anthropic\Client` di `AppServiceProvider` supaya bisa diganti fake di test.
- Setting lain: tabel settings yang ada (`Setting::getValue`), daftar di EPIC G.

### 5.14 Testing
- Feature test Pest untuk semua endpoint dan tool, dengan **SDK client palsu** (container binding) yang mengembalikan respons berskenario. Tidak ada panggilan API asli di test suite.
- Eval set (50+ pertanyaan EN/ID + red-team) dijalankan manual sebelum launch dan setiap kali prompt / model / effort berubah. Eval memakai API asli dan **berbiaya** — butuh persetujuan owner per run.
- Daftar lengkap di Lampiran C.

---

## 6. Metrik Keberhasilan
| Metrik | Target 60 hari setelah launch |
|---|---|
| % percakapan selesai tanpa manusia | ≥ 70% |
| Rating 👍 dari total rating | ≥ 80% |
| Klik link booking dari chat | Dilacak; baseline di 30 hari pertama |
| Booking yang berasal dari chat (link → order dalam 24 jam, `orders.source` atau parameter `ref=chat`) | Baseline di 30 hari pertama |
| Waktu balas AI p95 | ≤ 12 detik |
| Waktu ambil alih admin (jam kerja) p50 | ≤ 3 menit |
| Insiden kebocoran data booking | 0 |
| Biaya per percakapan | Dipantau; laporan bulanan |

---

## 7. Fase dan Estimasi (perkiraan kasar, tim boleh revisi)

| Fase | Isi | Estimasi |
|---|---|---|
| **Fase 1 — MVP web** | Widget web (EPIC A), AI + knowledge (B), harga (C), cek booking (D), link booking (E), setting dasar + kill switch + budget (G1 sebagian, I), log percakapan read-only di admin (F1, F2), monitoring dasar (J), test + eval | 10–12 hari kerja (1 BE + 1 FE) |
| **Fase 2 — Admin takeover** | Handover tool, Mode Menunggu / Manusia, inbox admin lengkap (F3–F5), notifikasi WhatsApp, jam kerja, form kontak, timeout lazy | 6–8 hari kerja |
| **Fase 3 — Aplikasi + streaming** | Layar chat Flutter (H), endpoint API, streaming SSE di web (opsional, §5.6) | 6–8 hari kerja |

Launch Fase 1 dulu ke 100% pengunjung web dengan `chat_enabled` di production **setelah** eval lulus. Fase 2 bisa dikerjakan paralel tetapi launch setelah Fase 1 stabil 1 minggu.

---

## 8. Risiko
| Risiko | Dampak | Mitigasi |
|---|---|---|
| AI menjawab salah (harga, kebijakan) | Customer kecewa, komplain | Harga hanya dari tool; knowledge dari situs; AI bilang "tidak tahu" jika tidak ada; eval sebelum launch; tombol "Tandai salah" |
| Kebocoran data booking | Masalah privasi serius | Otorisasi di backend; batas gagal verifikasi; red-team test |
| Biaya membengkak (bot / spam) | Tagihan tinggi | Rate limit, budget harian, reCAPTCHA opsional, kill switch |
| Worker PHP-FPM penuh karena request AI lama | Situs lambat | Timeout 45 detik; pantau; streaming hanya setelah cek kapasitas |
| Polling membebani database (cache & session di DB) | Situs lambat | Polling hanya saat perlu; endpoint polling ringan (query by index `conversation_id, id`); naikkan interval jika perlu |
| Tidak ada admin saat handover | Pengunjung menunggu | Jam kerja, timeout, form kontak |
| Isi Terms/FAQ lama atau salah | AI ikut salah | Admin review knowledge (G2) sebelum launch |

---

## 9. Ketergantungan
- Persetujuan menambah dependency `anthropic-ai/sdk` + `guzzlehttp/guzzle` (Composer).
- Akun Anthropic Console + API key production + batas pengeluaran di Console.
- WhatsApp group admin yang sudah dipakai `WhatsAppService` (config `services.whatsapp`).
- Review isi FAQ / Terms / Privacy oleh owner sebelum launch.

---

## 10. Pertanyaan Terbuka
1. **Model**: tetap `claude-opus-5-5`, atau uji model lebih murah (`claude-sonnet-5-5`, `claude-haiku-5-5`) dengan eval set? Keputusan owner setelah melihat biaya 2 minggu pertama.
2. **Retensi data**: 180 hari cukup? Perlu anonimisasi setelah N hari?
3. **Data driver**: saat cek booking, AI boleh menyebut nama depan driver dan plat nomor? Nomor telepon driver? (Usulan: nama depan + plat, telepon tidak.)
4. **Jam kerja admin** dan siapa saja admin yang boleh membalas chat (semua admin atau role khusus "CS")?
5. **Push notification** di aplikasi untuk balasan admin saat aplikasi tertutup — perlu Fase 4? (Saat ini FCM hanya untuk driver.)
6. **Aktivitas / tur dan ride sharing**: ikut dijawab AI dan dicek statusnya di Fase 1, atau airport transfer saja dulu?
7. **Teks pemberitahuan privasi** di widget: siapa yang menyetujui (owner / legal)?
8. **Atribusi booking**: tambah parameter `ref=chat` di link booking dan kolom sumber di `orders` untuk mengukur konversi?

---

## 11. Referensi Kode (sudah dicek, 13 Des 2026)
| Kebutuhan | Lokasi |
|---|---|
| Harga | `app/Services/CustomerTransferPricingService.php` — `estimate()`, `priceForVehicle()` |
| Zona | `app/Services/ZonePricingService.php`, `Zone::findContainingPoint()` |
| Geocode / cari lokasi | `LocationSearchController@search`, `@geocode` (route `locations.search`, `locations.geocode`), `app/Services/GeoService.php` |
| Akses booking | `app/Services/CustomerBookingAccess.php` — `find()`, `allows()`, `grant()`; cek email di `CustomerBookingAccessController` |
| Extra booking | `app/Services/BookingExtras.php` |
| Isi situs | `app/Services/SiteSettings.php` (FAQ, Terms, Privacy, layanan, kontak) |
| Halaman booking | route `booking.airport-transfer` → `CustomerOrderController@index` |
| Mata uang tampilan | `DisplayCurrency` |
| WhatsApp | `app/Services/WhatsAppService.php` — `sendGroupMessage()`, `sendPrivateMessage()` |
| reCAPTCHA | `RecaptchaService` |
| Layout publik (tempat widget) | `resources/js/components/Template/Footer.svelte` |
| Admin | `resources/js/layouts/AdminLayout.svelte`, `resources/js/components/Admin/Sidebar.svelte` |
| Polling Inertia | `usePoll` dari `@inertiajs/svelte` v3 |
| SSE (Fase 3) | `response()->eventStream()` di Laravel 13 |
| Flutter API client | `flutter/lib/services/api_client.dart` |
