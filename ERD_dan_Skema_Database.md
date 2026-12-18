# ERD & Skema Database: Sistem Antrian Online MPP Kota Parepare

**Status:** rev.8 menambah cetak ulang struk: `tickets.reprint_count`, `tickets.last_reprint_at`, `print_jobs.copy` (migrasi ke-18), peristiwa `REPRINTED`. rev.7 menambah tabel `print_jobs` (antrean cetak struk ESC/POS; migrasi ke-17). rev.6 menambah tabel `online_registrations` (pendaftaran online dengan QR; migrasi ke-16). rev.5 (mencocokkan dokumen dengan implementasi: isi `settings` yang sebenarnya, perilaku `wa_outbox`, catatan `counter_day_state`). Tidak ada perubahan skema sejak rev.4. rev.4, **semua pertanyaan terbuka sudah dijawab** (istirahat hanya menjeda panggilan, nama diisi petugas untuk tiket kiosk, nomor WA tersamar hanya untuk pimpinan). rev.4 menambah tabel `announcements` (media pengumuman TV). Migration ada di `database/migrations/` (15 file, 2026_12_10_000001 s/d 000015).
**Acuan:** `PRD_dan_Stack_MPP_Parepare.md` v1.1. Target: MariaDB 10.1.37 (InnoDB, utf8mb4), Laravel 8 / PHP 7.3.

## 1. Prinsip Desain

| Prinsip | Alasan |
|---|---|
| Semua tabel **InnoDB**, charset `utf8mb4`, kolom string yang diindeks **≤ 191 karakter** | Batas panjang indeks MariaDB 10.1 (`Schema::defaultStringLength(191)`) |
| **Tanpa kolom JSON**, tanpa CTE/window function, tanpa mengandalkan `CHECK` | Tidak didukung / tidak ditegakkan di MariaDB 10.1 |
| Status dan tipe disimpan sebagai **`varchar` + konstanta di kode**, bukan `ENUM` | Menambah nilai baru tidak perlu `ALTER TABLE` pada server yang tidak bisa diperbarui |
| Waktu bisnis (`issued_at`, `called_at`, dst.) memakai **`datetime` nullable**; `created_at/updated_at` standar Laravel | `TIMESTAMP` di MariaDB 10.1 punya perilaku default/auto-update yang membingungkan |
| Semua waktu **WITA**: `config/app.php timezone = Asia/Makassar` dan koneksi DB `timezone => '+08:00'` | `queue_date` dihitung aplikasi, bukan `CURDATE()` server |
| Status harian (nomor terakhir, penutupan manual) disimpan **per hari** (`*_day_state`) | Reset otomatis di hari berikutnya tanpa job reset, dan jadi baris yang dikunci `FOR UPDATE` |
| Layanan/loket **tidak pernah dihapus**, hanya `is_active = 0` | Menjaga riwayat tiket dan laporan; FK memakai `RESTRICT` |
| Tanpa tabel ringkasan/laporan | Rekap dihitung langsung dari `tickets` (ratusan baris/hari, cukup cepat dengan indeks) |
| Sesi, cache, dan rate limit memakai driver `file` | Menghindari tabel tambahan dan beban DB pada polling |

## 2. ERD

```mermaid
erDiagram
    users ||--o{ user_services : "ditugaskan / dipimpin"
    services ||--o{ user_services : "dilayani / dipantau"
    services ||--o{ counters : "punya loket"
    services ||--o{ service_schedules : "jadwal mingguan"
    services ||--o{ service_closures : "libur khusus"
    services ||--o{ service_day_state : "state harian"
    counters ||--o{ counter_day_state : "state harian"
    counters ||--o{ counter_sessions : "ditempati"
    users ||--o{ counter_sessions : "duduk di loket"
    services ||--o{ tickets : "diambil untuk"
    counters |o--o{ tickets : "dipanggil di"
    users |o--o{ tickets : "memanggil"
    tickets ||--o{ ticket_events : "riwayat"
    counters |o--o{ ticket_events : "di loket"
    users |o--o{ ticket_events : "oleh"
    tickets ||--o{ wa_outbox : "notifikasi"
    services ||--o{ queue_control_logs : "dikontrol"
    counters |o--o{ queue_control_logs : "dikontrol"
    users ||--o{ queue_control_logs : "dilakukan oleh"
    users ||--o{ announcements : "diunggah oleh"
    services ||--o{ online_registrations : "didaftar untuk"
    tickets ||--o| online_registrations : "terbit saat QR dipindai"
    tickets ||--o| print_jobs : "dicetak oleh"

    users {
        bigint id PK
        string name
        string username UK
        string password
        string position "jabatan, tampil di laporan"
        string role "admin / operator / pimpinan / kepala_mpp"
        boolean is_active
    }
    services {
        bigint id PK
        string code UK "A, B, ... huruf kode"
        string name
        text description
        text requirements
        int priority_ratio "default 3"
        int sort_order
        boolean is_active
    }
    user_services {
        bigint user_id PK
        bigint service_id PK
    }
    counters {
        bigint id PK
        bigint service_id FK
        int number "nomor loket"
        string name
        boolean is_active
    }
    service_schedules {
        bigint id PK
        bigint service_id FK
        int weekday "1=Senin ... 7=Minggu"
        time open_time
        time close_time
        time break_start "default 12:00, NULL = tanpa istirahat"
        time break_end "default 13:00"
    }
    service_closures {
        bigint id PK
        bigint service_id FK "NULL = semua layanan"
        date closure_date
        string reason
        bigint created_by FK
    }
    service_day_state {
        bigint service_id PK
        date queue_date PK
        int last_seq
        int consecutive_priority
        boolean issuing_closed
        bigint closed_by FK
        string closed_by_role
        string closed_reason
        datetime closed_at
    }
    counter_day_state {
        bigint counter_id PK
        date queue_date PK
        boolean is_closed
        string closed_reason
        bigint closed_by FK
        datetime closed_at
    }
    counter_sessions {
        bigint id PK
        bigint counter_id FK
        bigint user_id FK
        date queue_date
        datetime started_at
        datetime ended_at
        bigint active_counter_key UK "NULL jika sudah berakhir"
        bigint active_user_key UK "NULL jika sudah berakhir"
    }
    tickets {
        bigint id PK
        bigint service_id FK
        date queue_date
        int seq
        string ticket_number "mis. A-007"
        string public_token UK
        string source "online / kiosk"
        string customer_name "diisi petugas untuk tiket kiosk"
        bigint name_filled_by FK
        string phone "kosong untuk tiket kiosk"
        string priority_category "LANSIA / DISABILITAS / IBU_HAMIL / NULL"
        boolean is_priority
        bigint queue_rank
        string status
        bigint counter_id FK
        bigint called_by FK
        int call_count
        datetime issued_at
        datetime first_called_at
        datetime called_at
        datetime serving_started_at
        datetime finished_at
        datetime skipped_at
    }
    ticket_events {
        bigint id PK
        bigint ticket_id FK
        string event_type
        bigint counter_id FK
        bigint user_id FK
        string note
        datetime created_at
    }
    wa_outbox {
        bigint id PK
        bigint ticket_id FK
        string phone
        string message_type
        text body
        string status
        int retry_count
        datetime next_attempt_at
        datetime sent_at
        text last_error
    }
    queue_control_logs {
        bigint id PK
        bigint service_id FK
        bigint counter_id FK
        bigint user_id FK
        string action
        string reason_code
        string reason_note
        datetime created_at
    }
    settings {
        string key PK
        text value
    }
    announcements {
        bigint id PK
        string title
        string caption
        string media_type "IMAGE / VIDEO"
        string file_path
        int duration_seconds "gambar saja"
        int sort_order
        boolean is_active
        datetime starts_at
        datetime ends_at
        bigint created_by FK
    }
```

`settings` berdiri sendiri (tanpa relasi).

## 3. Kamus Data

Notasi: **PK** primary key, **UK** unique, **FK** foreign key (semua `ON DELETE RESTRICT` kecuali disebut), **N** nullable. Semua tabel (kecuali yang disebut) punya `created_at`, `updated_at` (N) standar Laravel. `id` = `bigint unsigned auto_increment`.

### 3.1 `users`
| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint unsigned PK | |
| name | varchar(100) | |
| username | varchar(50) UK | Login petugas (bukan email) |
| password | varchar(255) | bcrypt |
| position | varchar(100) N | Jabatan (mis. "Kepala MPP", "Pimpinan Loket A"); ditampilkan di laporan |
| role | varchar(20) | `admin`, `operator`, `pimpinan` (pimpinan loket), `kepala_mpp`. Satu pengguna satu peran. Lihat 3.15 |
| is_active | tinyint(1) default 1 | Non-aktif = tidak bisa login |
| remember_token | varchar(100) N | |

### 3.2 `services`
| Kolom | Tipe | Catatan |
|---|---|---|
| code | varchar(3) UK | Huruf kode layanan (A, B, ... atau 2 huruf jika lebih dari 26) |
| name | varchar(120) | |
| description | text N | Info singkat untuk pemohon |
| requirements | text N | Syarat layanan |
| priority_ratio | tinyint unsigned default 3 | Setelah N panggilan prioritas berturut-turut, 1 reguler dipanggil |
| sort_order | smallint default 0 | Urutan tampil di kiosk/TV |
| is_active | tinyint(1) default 1 | |

### 3.3 `user_services` (pivot; sebelumnya `operator_services`)
| Kolom | Tipe | Catatan |
|---|---|---|
| user_id | FK users | PK gabungan `(user_id, service_id)` |
| service_id | FK services | Untuk `operator`: layanan yang boleh dipanggil/dibuka/ditutup. Untuk `pimpinan`: layanan yang boleh dilihat laporannya. `admin` dan `kepala_mpp` tidak butuh baris (akses semua layanan) |

### 3.4 `counters` (loket)
| Kolom | Tipe | Catatan |
|---|---|---|
| service_id | FK services | |
| number | tinyint unsigned | Nomor loket dalam layanan (1, 2) |
| name | varchar(50) | Label tampil, mis. "Loket 2" |
| is_active | tinyint(1) default 1 | |
| | UK `(service_id, number)` | |

### 3.5 `service_schedules`
| Kolom | Tipe | Catatan |
|---|---|---|
| service_id | FK services | |
| weekday | tinyint | 1 = Senin ... 7 = Minggu (ISO) |
| open_time | time | |
| close_time | time | Batas pengaman penutupan otomatis |
| break_start | time N | Awal jam istirahat tetap; default dari `settings.default_break_start` (`12:00`) dan sama untuk semua layanan, tetapi bisa diubah per layanan. **Istirahat hanya menjeda panggilan**; pemohon tetap boleh mengambil nomor |
| break_end | time N | Akhir istirahat; default `13:00`. Keduanya terisi atau keduanya kosong, dan harus berada di antara `open_time` dan `close_time` (divalidasi aplikasi) |
| | UK `(service_id, weekday)` | Satu jam buka per hari plus satu istirahat tetap. Tidak ada baris = layanan libur di hari itu |

### 3.6 `service_closures` (libur/tutup khusus)
| Kolom | Tipe | Catatan |
|---|---|---|
| service_id | FK services **N** | `NULL` = semua layanan (libur umum) |
| closure_date | date | |
| reason | varchar(150) N | |
| created_by | FK users | |
| | Indeks `(closure_date, service_id)` | Tidak ada UK karena `NULL` pada `service_id`; duplikat dicegah di aplikasi |

### 3.7 `service_day_state` (baris yang dikunci)
| Kolom | Tipe | Catatan |
|---|---|---|
| service_id, queue_date | **PK gabungan** | Dibuat lazily dengan `INSERT IGNORE`, lalu `SELECT ... FOR UPDATE` |
| last_seq | int unsigned default 0 | Nomor urut terakhir yang terbit hari ini |
| consecutive_priority | tinyint unsigned default 0 | Jumlah panggilan prioritas berturut-turut |
| issuing_closed | tinyint(1) default 0 | Tutup Nomor manual |
| closed_by | FK users N | |
| closed_by_role | varchar(20) N | Menentukan siapa yang boleh membuka: yang ditutup admin hanya dibuka admin |
| closed_reason | varchar(150) N | |
| closed_at | datetime N | |

### 3.8 `counter_day_state` (Tutup Loket/istirahat)
| Kolom | Tipe | Catatan |
|---|---|---|
| counter_id, queue_date | **PK gabungan** | Tidak ada baris = loket terbuka. Karena kunci gabungan, aplikasi membacanya lewat query builder (`DB::table`), bukan model Eloquent; penulisan dilakukan di dalam kunci `service_day_state` layanan terkait |
| is_closed | tinyint(1) | |
| closed_reason | varchar(150) N | |
| closed_by | FK users N | |
| closed_at | datetime N | |

### 3.9 `counter_sessions` (siapa duduk di loket mana)
| Kolom | Tipe | Catatan |
|---|---|---|
| counter_id | FK counters | |
| user_id | FK users | |
| queue_date | date | |
| started_at | datetime | |
| ended_at | datetime N | |
| active_counter_key | bigint unsigned **UK N** | Diisi `counter_id` saat aktif, `NULL` saat berakhir. Memastikan 1 loket hanya punya 1 sesi aktif |
| active_user_key | bigint unsigned **UK N** | Diisi `user_id` saat aktif, `NULL` saat berakhir. Memastikan 1 operator hanya di 1 loket |

Catatan: UK yang mengizinkan banyak `NULL` adalah cara menegakkan "satu sesi aktif" tanpa partial index (tidak ada di MariaDB 10.1).

### 3.10 `tickets` (inti)
| Kolom | Tipe | Catatan |
|---|---|---|
| service_id | FK services | |
| queue_date | date | Tanggal antrian (WITA) |
| seq | int unsigned | Nomor urut per layanan per hari |
| ticket_number | varchar(10) | Disimpan agar tidak berubah jika kode layanan diubah. Contoh `A-007` |
| public_token | char(32) UK | Token acak untuk URL Tiket Digital; ID tiket tidak diekspos |
| source | varchar(10) | `online` atau `kiosk` |
| customer_name | varchar(100) N | **Wajib untuk laporan.** Online: wajib diisi di form. Kiosk (tanpa keyboard): kosong saat terbit, **diisi petugas loket** di dashboard operator; tiket kiosk tidak bisa `DONE` sebelum nama terisi. Tiket `SKIPPED`/`CANCELLED` tanpa nama dikecualikan. Kolom nullable di DB agar tiket kiosk bisa terbit cepat |
| name_filled_by | FK users N | Petugas yang mengisi nama (untuk tiket kiosk) |
| phone | varchar(20) N | Format ternormalisasi `628...`; kiosk opsional |
| priority_category | varchar(20) N | `LANSIA`, `DISABILITAS`, `IBU_HAMIL`; tetap tersimpan walau diturunkan |
| is_priority | tinyint(1) default 0 | Status prioritas **saat ini**; jadi 0 jika diturunkan operator |
| queue_rank | bigint unsigned | Urutan di dalam kelasnya. Awal = `seq × 1000`. Saat tiket terlewat diaktifkan kembali, dihitung di antara dua tiket (disisipkan) |
| status | varchar(15) | `WAITING`, `CALLED`, `SERVING`, `DONE`, `SKIPPED`, `CANCELLED` |
| counter_id | FK counters N | Loket yang terakhir memanggil |
| called_by | FK users N | |
| call_count | tinyint unsigned default 0 | Jumlah panggilan termasuk recall (batas 3) |
| issued_at | datetime | Waktu terbit; dasar hitung waktu tunggu |
| first_called_at | datetime N | Panggilan pertama; waktu tunggu = `first_called_at − issued_at` |
| called_at | datetime N | Panggilan terakhir |
| serving_started_at | datetime N | |
| finished_at | datetime N | Waktu layanan = `finished_at − serving_started_at` |
| skipped_at | datetime N | |
| demoted_by | FK users N | Operator yang menurunkan prioritas |
| demoted_at | datetime N | |
| created_ip | varchar(45) N | Untuk rate limit/investigasi spam |

Indeks:
| Indeks | Fungsi |
|---|---|
| **UK** `(service_id, queue_date, seq)` | Pengaman kedua anti nomor ganda |
| **UK** `public_token` | Tiket Digital |
| `(service_id, queue_date, status, is_priority, queue_rank)` | Mengambil tiket berikutnya (query panggil) dan menghitung sisa antrian |
| `(queue_date, status)` | Monitor live admin, TV |
| `(phone, service_id, queue_date, status)` | Aturan 1 WA = 1 tiket aktif per layanan |
| `(counter_id, status)` | Tiket yang sedang dipanggil/dilayani di loket |

### 3.11 `ticket_events` (riwayat + sumber suara TV)
| Kolom | Tipe | Catatan |
|---|---|---|
| ticket_id | FK tickets | |
| event_type | varchar(20) | `ISSUED`, `CALLED`, `RECALLED`, `SERVING`, `DONE`, `SKIPPED`, `REACTIVATED`, `DEMOTED`, `CANCELLED` |
| counter_id | FK counters N | |
| user_id | FK users N | |
| note | varchar(150) N | |
| created_at | datetime | Tanpa `updated_at` |
| | Indeks `(event_type, id)` | TV menyimpan `last_event_id`; event `CALLED`/`RECALLED` baru memicu suara. Recall tidak mengubah status tiket, tetapi tetap menghasilkan event baru |
| | Indeks `(ticket_id, id)` | |

### 3.12 `wa_outbox`
| Kolom | Tipe | Catatan |
|---|---|---|
| ticket_id | FK tickets N | |
| phone | varchar(20) | |
| message_type | varchar(20) | `TICKET_ISSUED`, `NEAR_TURN`, `CALLED` |
| body | text | Isi pesan final |
| status | varchar(12) | `PENDING`, `PROCESSING`, `SENT`, `FAILED` |
| retry_count | tinyint unsigned default 0 | |
| next_attempt_at | datetime N | Jadwal coba berikut (backoff) |
| locked_at | datetime N | Penanda worker yang sedang memproses; dilepas jika terlalu lama |
| sent_at | datetime N | |
| gateway_message_id | varchar(100) N | |
| last_error | text N | |
| | **UK** `(ticket_id, message_type)` | Mencegah pesan ganda untuk event yang sama; antrean memakai `insertOrIgnore` sehingga idempoten |
| | Catatan perilaku | Worker mengklaim baris dengan `UPDATE ... WHERE status='PENDING'` (atomik). `next_attempt_at` juga menjadi acuan kedaluwarsa: pesan yang lewat jatuh tempo lebih dari batas per jenis (CALLED 10, NEAR_TURN 15, TICKET_ISSUED 120 menit) ditandai `FAILED` "Kedaluwarsa". Backoff 30 detik lalu 2 menit, maksimal 3 percobaan. `PROCESSING` yang `locked_at`-nya lebih dari 5 menit dikembalikan ke `PENDING`. **Kirim ulang** dari admin mengembalikan baris `FAILED` ke `PENDING` dengan `retry_count = 0` dan `next_attempt_at = now()` |
| | Indeks `(status, next_attempt_at)` | Dipakai worker |

### 3.13 `queue_control_logs` (audit buka/tutup)
| Kolom | Tipe | Catatan |
|---|---|---|
| service_id | FK services | |
| counter_id | FK counters N | Terisi untuk Tutup/Buka Loket |
| user_id | FK users | |
| action | varchar(20) | `CLOSE_ISSUING`, `OPEN_ISSUING`, `CLOSE_COUNTER`, `OPEN_COUNTER` |
| reason_code | varchar(20) N | `ISTIRAHAT`, `KELUAR_LOKET` (petugas meninggalkan loket karena keperluan tertentu), `KUOTA_PENUH`, `KENDALA_SISTEM`, `LAINNYA` |
| reason_note | varchar(150) N | |
| created_at | datetime | |
| | Indeks `(service_id, created_at)` | |

### 3.14 `settings`
| Kolom | Tipe | Catatan |
|---|---|---|
| key | varchar(100) **PK** | |
| value | text N | |

Kunci yang dipakai aplikasi: `default_break_start` (12:00), `default_break_end` (13:00), `running_text`, `max_recall` (3), `near_turn_threshold` (2), `online_rate_limit_per_hour` (10), `wa_gateway` (`null` = nonaktif, `http`), `wa_throttle_ms` (1500), dan `kiosk_key` (kunci alamat kiosk, dibuat `php artisan kiosk:key`). Nilai disimpan sebagai teks dan dibaca lewat `Setting::getValue($key, $default)`; kunci yang belum ada memakai bawaan di kode.
Catatan keamanan: **token dan URL gateway WA hanya di `.env`** (`WA_GATEWAY_*`, dibaca lewat `config/wa.php`), tidak ada `wa_gateway_token` di tabel ini. `kiosk_key` adalah rahasia: jangan ditampilkan kepada selain admin.

### 3.14b `announcements` (media pengumuman di TV)
| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| title | varchar(100) | Tampil di bawah area media TV |
| caption | varchar(200) N | Keterangan singkat |
| media_type | varchar(10) | `IMAGE` atau `VIDEO` |
| file_path | varchar(191) | Relatif terhadap `storage/app/public/announcements`; file fisik tidak disimpan di DB |
| original_name | varchar(150) | Nama berkas asli (untuk admin) |
| mime_type | varchar(50) | `image/jpeg`, `image/png`, `image/webp`, `video/mp4` |
| file_size | int unsigned | Byte |
| duration_seconds | smallint unsigned | Lama tayang gambar, default 10. Video diputar sampai selesai |
| sort_order | int | Urutan playlist |
| is_active | boolean | Admin dapat menyalakan/mematikan tanpa menghapus |
| starts_at / ends_at | datetime N | Jendela tayang; NULL = tanpa batas |
| created_by | FK users | Admin pengunggah (`RESTRICT`) |
| | Indeks `(is_active, sort_order)` | Dipakai TV saat memuat playlist |

Aturan: TV membaca playlist lewat endpoint ringan (`Announcement::playable()`), bukan lewat polling panggilan. Batas unggah (usulan): gambar 5 MB, video 50 MB; harus diselaraskan dengan `upload_max_filesize`/`post_max_size` PHP di server. Hanya `admin` yang boleh mengelola. Jika playlist kosong, TV menampilkan jam layanan hari ini.

### 3.14c `online_registrations` (pendaftaran online dengan QR)
| Kolom | Tipe | Catatan |
|---|---|---|
| service_id | FK services | `RESTRICT` |
| queue_date | date | Hari pendaftaran; QR hanya berlaku pada hari ini |
| customer_name | varchar(100) | Wajib; disalin ke tiket saat QR dipindai |
| phone | varchar(20) | Format 628...; disalin ke tiket |
| token | char(32) **UK** | Isi QR (huruf kecil + angka, acak). Payload QR = `MPP` + token huruf besar. Rahasia |
| status | varchar(10) | `REGISTERED`, `CLAIMED`. "Kedaluwarsa" tidak disimpan: `REGISTERED` dengan `expires_at` lewat |
| expires_at | datetime | Jam tutup layanan pada hari itu |
| ticket_id | FK tickets N, **UK** | Terisi saat QR dipindai; satu pendaftaran = paling banyak satu tiket |
| claimed_at | datetime N | |
| created_ip | varchar(45) N | Disalin ke `tickets.created_ip` saat QR dipindai |
| | Indeks `(phone, service_id, queue_date, status)` | Aturan satu WA satu pendaftaran aktif |

Aturan: mendaftar **tidak** menyentuh `tickets` maupun `service_day_state`. Saat QR dipindai, baris pendaftaran dikunci (`SELECT ... FOR UPDATE`), lalu tiket diterbitkan lewat `TicketIssuer` (yang mengunci `service_day_state`), dan baris diubah menjadi `CLAIMED`. Urutan kunci selalu pendaftaran lalu state layanan, jadi tidak ada siklus kebuntuan. Pemindaian ganda pada QR yang sama menghasilkan satu tiket.

### 3.14d `print_jobs` (antrean cetak struk jalur ESC/POS)
| Kolom | Tipe | Catatan |
|---|---|---|
| ticket_id | FK tickets | `CASCADE`. Bersama `copy` membentuk kunci unik |
| copy | tinyint unsigned | 0 = struk pertama, n = cetak ulang ke-n. **UK (ticket_id, copy)**: satu salinan satu pekerjaan, jadi struk yang sama tidak tercetak dua kali |
| status | varchar(10) | `PENDING`, `PRINTING`, `DONE`, `FAILED` |
| attempts | tinyint unsigned | Bertambah saat klaim; maksimum 3 |
| available_at | datetime | Waktu paling cepat dicoba (jeda ulang 5 dan 15 detik) |
| claimed_at | datetime N | Untuk mengembalikan pekerjaan yang macet (> 60 detik) |
| printed_at | datetime N | |
| last_error | varchar(255) N | Pesan galat terakhir |
| | Indeks `(status, available_at)` | Pengambilan pekerjaan berikutnya |

Cetak ulang (kiosk): `tickets.reprint_count` (tinyint, batas `printer.max_reprints` = 3) bertambah di bawah `lockForUpdate` pada baris tiket, `tickets.last_reprint_at` membuka halaman tiket kiosk 10 menit lagi, dan tiket dicatat `ticket_events` bertipe `REPRINTED`. Hanya tiket hari ini berstatus WAITING atau CALLED.

Aturan: dibuat hanya pada jalur ESC/POS, sesudah tiket terbit (di luar transaksi penguncian tiket; bila gagal dibuat, tiket tetap sah). Klaim atomik `UPDATE ... WHERE status='PENDING'`. Pekerjaan `PENDING` yang lebih dari 10 menit ditandai `FAILED` (tidak dicetak). Kegagalan di tabel ini tidak pernah memengaruhi antrean.

### 3.15 Peran & Hak Akses (`users.role` + `user_services`)

| Peran | `role` | Cakupan data | Hak |
|---|---|---|---|
| Admin | `admin` | Semua layanan | Semua: master data, pengguna, jadwal, override buka/tutup, log WA, monitor, semua laporan |
| Petugas loket | `operator` | Layanan di `user_services` | Dashboard operator, panggil/recall/layani/lewati, Tutup/Buka Nomor dan Loket milik layanannya |
| Pimpinan loket | `pimpinan` | **Hanya** layanan di `user_services` | **Hanya baca:** laporan layanannya, monitor live layanannya, ekspor CSV. Tidak bisa memanggil atau mengubah apa pun |
| Kepala MPP | `kepala_mpp` | Semua layanan | **Hanya baca:** laporan semua layanan + perbandingan antar layanan, monitor live semua loket, ekspor CSV |

Aturan:
- **Pembatasan cakupan wajib ditegakkan di query/policy server** (mis. `Policy` + *global scope* berdasarkan `user_services`), bukan sekadar menyembunyikan menu. Uji: pimpinan A membuka URL laporan layanan B harus ditolak (403).
- Peran `pimpinan` dan `kepala_mpp` tidak punya sesi loket (`counter_sessions`) dan tidak muncul di pilihan operator.
- Nomor WA di laporan untuk `pimpinan` ditampilkan **tersamar** (mis. `0812****345`). `kepala_mpp` dan `admin` melihat **penuh**.
- Ekspor CSV mencatat siapa yang mengunduh (cukup ke log aplikasi Laravel, tanpa tabel baru).

## 4. Pemetaan Kebutuhan PRD ke Skema

| Kebutuhan PRD | Dipenuhi oleh |
|---|---|
| Tanpa nomor ganda (2 operator) | `service_day_state` dikunci `FOR UPDATE` + UK `(service_id, queue_date, seq)` |
| Prioritas + starvation guard (3) | `tickets.is_priority`, `services.priority_ratio`, `service_day_state.consecutive_priority` |
| Sisip tiket terlewat | `tickets.queue_rank`, status `SKIPPED` → `WAITING` |
| 1 WA = 1 tiket aktif per layanan | Indeks `(phone, service_id, queue_date, status)` dicek **di dalam transaksi yang sama** yang mengunci `service_day_state` (jadi tidak bisa tembus lewat balapan) |
| Jadwal per layanan + libur khusus | `service_schedules`, `service_closures` |
| Layanan bertambah tanpa ubah kode | `services` (kode, nama, rasio prioritas) + `counters` + jadwal, semua data-driven |
| Tutup/Buka Nomor oleh petugas | `service_day_state.issuing_closed` + `closed_by_role` |
| Tutup Loket (istirahat) | `counter_day_state` |
| Operator hanya mengelola layanannya | `user_services` + `users.role = operator` |
| Pimpinan loket melihat laporan layanannya saja; Kepala MPP melihat semua | `users.role` (`pimpinan`, `kepala_mpp`) + `user_services` + policy/scope di server |
| Jam istirahat tetap 12.00-13.00 | `service_schedules.break_start`, `break_end` |
| Nama pemohon wajib untuk laporan (kiosk tanpa keyboard) | `tickets.customer_name`: diwajibkan di form online; untuk kiosk diisi petugas (`name_filled_by`) dan menjadi syarat `DONE` |
| Petugas meninggalkan loket sewaktu-waktu | `counter_day_state` (Tutup Loket) + `queue_control_logs.reason_code = KELUAR_LOKET` |
| Audit buka/tutup | `queue_control_logs` |
| TV: suara tiap panggilan/recall | `ticket_events` (`last_event_id`) |
| TV: gambar/video pengumuman dari admin | `announcements` (playlist, urutan, jadwal tayang) |
| Tiket digital aman dan live | `tickets.public_token` + status |
| WA tidak memblokir antrian | `wa_outbox` + worker (status, retry, backoff, UK anti duplikat) |
| Laporan waktu tunggu & layanan, online vs walk-in, no-show | Kolom waktu pada `tickets` + `source` + `status` |
| Rekap per operator/loket | `tickets.called_by`, `counter_id`, atau `counter_sessions` |

## 5. Alur Transaksi Kunci (ringkas, bukan kode final)

**Terbit tiket**
1. `INSERT IGNORE` baris `service_day_state (service_id, queue_date)`.
2. `BEGIN` → `SELECT ... FOR UPDATE` baris itu.
3. Validasi: layanan aktif, jadwal buka (dan bukan libur), `issuing_closed = 0`, jam tutup belum lewat, nama terisi (khusus online), aturan 1 WA = 1 tiket aktif. **Jam istirahat tidak menghalangi penerbitan**; tiket yang terbit saat istirahat berstatus `WAITING` dan baru dipanggil setelah istirahat.
4. `last_seq = last_seq + 1`; `INSERT` ke `tickets` (`queue_rank = seq × 1000`); `INSERT` event `ISSUED` + `wa_outbox` (jika ada nomor WA).
5. `COMMIT`.

**Panggil Berikutnya**
1. `BEGIN` → `SELECT ... FOR UPDATE` pada `service_day_state` layanan itu.
2. Validasi: loket tidak ditutup, operator punya sesi aktif di loket itu, **bukan jam istirahat layanan**. Selama istirahat tombol Panggil nonaktif; tiket yang sudah `CALLED`/`SERVING` tetap boleh diselesaikan.
3. Pilih kandidat:
   - jika `consecutive_priority ≥ priority_ratio` dan ada tiket reguler `WAITING` → ambil reguler terkecil `queue_rank`;
   - selain itu, ambil prioritas terkecil `queue_rank`; jika tidak ada, ambil reguler.
4. `UPDATE` tiket → `CALLED` (loket, operator, waktu, `call_count`); atur `consecutive_priority` (+1 jika prioritas, reset 0 jika reguler).
5. `INSERT` event `CALLED`; `INSERT` `wa_outbox` (`CALLED`, dan `NEAR_TURN` untuk tiket ke-2 berikutnya).
6. `COMMIT`.

Kedua operator pada layanan 2 loket mengunci baris yang sama, jadi panggilan kedua menunggu beberapa milidetik dan mendapat tiket berikutnya.

**Selesai (`DONE`)**
1. Validasi: tiket berstatus `SERVING`, dan `customer_name` tidak kosong (untuk tiket kiosk, petugas mengisinya lebih dulu; kolom `name_filled_by` terisi).
2. `UPDATE` status `DONE`, `finished_at`; `INSERT` event `DONE`.

## 6. Keputusan Desain yang Perlu Anda Setujui

| # | Keputusan | Usulan saya | Alternatif |
|---|---|---|---|
| 1 | Urutan antrian | `queue_rank` (seq × 1000) agar tiket terlewat bisa disisipkan | Pakai `seq` saja; tiket terlewat selalu "Panggil Sekarang" tanpa sisip |
| 2 | Status harian | Tabel `*_day_state` per hari (reset otomatis) | Kolom flag di `services`/`counters` + job reset tengah malam |
| 3 | Jadwal | **DISETUJUI (rev.2):** 1 jam buka per hari per layanan + **1 istirahat tetap** (`break_start`/`break_end`, default 12.00-13.00) | Banyak interval/hari (tidak dipakai) |
| 4 | Sesi loket | **DISETUJUI (rev.2):** tabel `counter_sessions` dengan UK trik `NULL` (dibutuhkan untuk jam kerja operator) | `counters.current_user_id` (tidak dipakai) |
| 5 | Libur | Satu tabel `service_closures`, `service_id NULL` = semua layanan | Tabel `holidays` terpisah |
| 6 | Nomor tiket | Disimpan di `ticket_number` | Dihitung dari kode layanan + seq saat ditampilkan |
| 7 | Status/tipe | `varchar` + konstanta kode | `ENUM` |
| 8 | Penghapusan | Tanpa `deleted_at`; hanya `is_active` | Soft delete |
| 9 | Data lama | Seluruh tiket disimpan permanen (kecil), tanpa job pengarsipan di MVP | Arsip/purge tiket lama |

## 7. Keputusan Final (rev.3)
1. **Jam istirahat:** pemohon tetap boleh mengambil nomor selama istirahat; hanya **panggilan** yang dijeda. Kiosk dan form online menampilkan "Istirahat sampai 13.00, nomor tetap bisa diambil".
2. **Jam istirahat sama untuk semua layanan** (default 12.00-13.00 dari `settings`), tetapi bisa diubah per layanan. Jika petugas perlu meninggalkan loket sewaktu-waktu, gunakan **Tutup Loket** dengan alasan `KELUAR_LOKET`.
3. **Nama pemohon:** wajib. Kiosk tidak punya keyboard, jadi tiket kiosk terbit **tanpa nama dan tanpa nomor WA**, lalu **petugas loket mengisi nama** sebelum menyelesaikan tiket. Akibatnya, pemohon walk-in tidak menerima notifikasi WA (mereka mengandalkan TV dan audio).
4. **Nomor WA di laporan:** tersamar untuk `pimpinan`; penuh untuk `kepala_mpp` dan `admin`.
5. **Petugas loket tidak melihat rekap harian.** Laporan hanya untuk `pimpinan`, `kepala_mpp`, dan `admin`.
6. `counter_sessions` dipertahankan; peran pelapor `pimpinan` dan `kepala_mpp` ditambahkan.
7. **Media pengumuman TV (rev.4):** admin mengunggah gambar/video lewat tabel `announcements`; file disimpan di disk (`storage/app/public/announcements`), bukan di database. Tidak ada pengumuman per layanan di MVP.
8. **Layanan, loket, dan pengguna tidak dihapus (rev.5):** FK `restrict` dipertahankan; yang ada hanya `is_active`. Kode layanan tidak bisa diubah setelah dibuat karena sudah tercetak pada nomor tiket. `service_closures` dan `announcements` boleh dihapus (tidak ada tabel lain yang merujuknya).
9. **Konfigurasi rahasia (rev.5):** `settings.kiosk_key` (alamat kiosk) ada di database; token gateway WA tidak (hanya `.env`).
11. **Cetak struk dua jalur (rev.7):** `print_jobs` hanya dipakai jalur ESC/POS; jalur Chrome tidak menyentuh server saat mencetak.
10. **Pendaftaran online = QR (rev.6):** nomor tidak terbit saat mendaftar; `online_registrations` menampung data pemohon sampai QR dipindai di kiosk, lalu tiket (`source = online`) terbit dengan nama dan WA tersebut.

Tidak ada pertanyaan terbuka. Langkah berikutnya: persetujuan akhir skema, lalu migration.
