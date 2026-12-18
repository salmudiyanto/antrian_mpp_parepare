# Product Research & Validation: Sistem Antrian Online MPP Terintegrasi WhatsApp

**Konteks Proyek:** Sistem Antrian Online khusus untuk 1 lokasi Mal Pelayanan Publik (proyek internal/Pemda) dengan 12 loket layanan terpisah (sebagian memiliki 2 operator paralel), pendaftaran real-time hari-H via Web/QR (Nama, No. WA, Layanan), notifikasi WhatsApp, TV Display + audio panggilan, mode Kiosk Walk-in + cetak thermal (untuk lansia/tanpa HP), dan dashboard operator responsif untuk tablet/PC meja loket.
**Profil Eksekutor & Batasan:** Solo developer full-time (~6–8 jam/hari), target MVP **20 hari kerja (±160 jam)**, menggunakan **PHP 7.4** pada **server lokal / on-premise Pemda** dengan akses terbatas.

---

## Ringkasan Eksekutif (Validasi Produk)

Ide ini **valid dan layak dieksekusi**, dengan catatan kritis pada **strategi pengemasan teknologi (*architecture scoping*)**. Masalah utama di MPP saat ini—pemohon harus hadir fisik hanya untuk antre, penumpukan di depan loket, dan pengelolaan 12 layanan dengan kapasitas operator tidak seragam—adalah *pain point* nyata yang belum terselesaikan secara murah oleh solusi enterprise maupun SaaS generik.

> **Peringatan Penting (Scope Creep Check):**
> Kombinasi *Web Pemohon + Dashboard Operator + TV Display + Audio Panggilan + Kiosk Walk-in + Printer Thermal + Perangkat Meja Operator + WhatsApp Gateway* berisiko **gagal selesai dalam 20 hari kerja** jika dibangun dengan pendekatan *native hardware/daemon* (aplikasi tablet native, driver USB ESC/POS di PHP, server WebSocket terpisah).
>
> **Solusi Strategis:** Gunakan pendekatan **100% Browser-First & Zero-Hardware-Driver**. Seluruh komponen (layar operator di tablet/PC, layar Kiosk, cetak struk thermal, hingga TV Display + audio) berjalan sebagai halaman web dari satu aplikasi PHP 7.4 yang sama. Dengan cara ini, seluruh kebutuhan Anda tetap masuk ke dalam MVP 20 hari tanpa mengorbankan kualitas inti.

---

## 1. Analisis 10 Kompetitor Nyata & Celah Peluang

Berikut 10 produk nyata yang relevan di pasar Indonesia maupun global (kategori MPP/Pemerintah, SaaS lokal, dan Enterprise QMS):

| No | Nama Produk | Kategori & Asal | Model Deploy & Biaya | Keunggulan Utama | Kekurangan / Batasan Nyata | Celah Peluang untuk Sistem MPP Anda |
| :- | :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | **Qiwii** (`qiwii.id`) | Smart Queue SaaS & Kiosk (Indonesia) | Cloud SaaS berlangganan + paket Kiosk Android | Banyak dipakai MPP & RS di Indonesia; punya fitur *Antri dari Rumah*, AI Chat Assistant WhatsApp, panel CSO, survei IKM, dan kiosk fisik. | Ketergantungan pada model berlangganan vendor & cloud eksternal; paket hardware Kiosk menambah CapEx; kustomisasi aturan lokal Pemda terikat roadmap vendor. | Sistem **on-premise tanpa biaya lisensi per-bulan**, data tetap di server Pemda, dan aturan loket disesuaikan persis dengan SOP MPP setempat. |
| 2 | **C2000 / AlatAntrian** (`cendana2000.co.id` / `alatantrian.com`) | Hardware Kiosk + Software QMS (Indonesia) | On-premise + pengadaan hardware khusus (RAB/CapEx tinggi) | Sangat matang untuk instansi publik/RS; kiosk plat besi kokoh, printer autocutter, *voice over* jernih, integrasi BPJS/SMS/WA. | Biaya pengadaan awal mahal karena terikat paket hardware industri; butuh ruang lobi & perawatan fisik printer/kiosk; proses kustomisasi lambat. | Solusi **software-first hemat anggaran** yang bisa memakai TV, PC/tablet, dan printer thermal standar yang sudah dimiliki atau mudah dibeli lokal. |
| 3 | **Qmatic (via Exaque)** (`qmatic.com` / `exaque.com`) | Enterprise Customer Journey Management (Global / Mitra RI) | Enterprise license (On-premise/Cloud) + implementasi konsultan | Sangat tangguh untuk orkestrasi alur kompleks, *mobile ticket*, analitik SLA & performa staf sangat mendalam. | Harga kelas enterprise (mahal untuk Pemda daerah); implementasi panjang dan bergantung pada integrator/vendor resmi untuk perubahan alur. | Implementasi cepat (20 hari), UI sederhana berbahasa Indonesia yang dipahami operator non-teknis & pemohon lansia tanpa pelatihan panjang. |
| 4 | **MPP Digital** (`mppdigital.go.id`) | Aplikasi Resmi Pemerintah Pusat (KemenPANRB & Kemendagri) | Aplikasi Android terpusat milik pemerintah | Terintegrasi secara nasional untuk pengajuan layanan perizinan/kependudukan daring sehingga warga tidak perlu datang jika layanan full-online. | Fokus pada pengajuan berkas digital (tidak menggantikan manajemen antrian fisik real-time di gedung MPP); wajib registrasi akun NIK + OTP email/SMS yang cukup rumit bagi sebagian warga; banyak daerah tetap butuh sistem antrian fisik terpisah. | Fokus **antrian tatap muka real-time tanpa registrasi akun/NIK yang rumit** (cukup Nama + No. WA atau walk-in sekali klik) yang melengkapi kebutuhan fisik di gedung MPP. |
| 5 | **AntreanKu** (`antreanku.com`) | SaaS Antrian Digital QR & TV (Indonesia) | Cloud SaaS bulanan/tahunan | Sangat ringan: scan QR tanpa aplikasi, booking slot waktu, display TV dengan suara bahasa Indonesia, dan multi-outlet. | Bergantung penuh pada internet & cloud; tidak didesain khusus untuk tata kelola birokrasi/MPP on-premise (mis. pembagian 2 operator paralel dalam 1 layanan & mode walk-in lansia terpadu). | Dukungan eksplisit **1 pool antrian untuk 2 operator paralel**, jalan di server lokal Pemda, dan integrasi alur walk-in thermal untuk lansia. |
| 6 | **WaitHub** (`waithub.id`) | SaaS Antrian Digital + WhatsApp (Indonesia) | Cloud SaaS | Menyediakan antrian digital yang terhubung dengan notifikasi status melalui WhatsApp sehingga pelanggan tidak terpaku di ruang tunggu. | Data tersimpan di cloud pihak ketiga; keterbatasan integrasi langsung dengan TV Display + audio + printer thermal lokal di gedung Pemda. | Kontrol penuh atas server on-premise Pemda dan sinkronisasi langsung antara **WhatsApp, TV Display ruang tunggu, dan meja loket**. |
| 7 | **Waitwhile** (`waitwhile.com`) | Virtual Queue & Appointment SaaS (Global) | Cloud SaaS (berbasis kuota kunjungan bulanan) | UX sangat modern, mendukung pesan 2 arah (SMS/WhatsApp), webhook/API lengkap, dan analitik waktu tunggu real-time. | Biaya berlangganan dalam USD dengan batas kuota kunjungan pada paket murah (lonjakan pengunjung MPP bisa membengkakkan biaya); tidak fokus ke cetak thermal walk-in lokal. | Tidak ada batasan kuota kunjungan bulanan (*unlimited visitors*), antarmuka Bahasa Indonesia penuh, dan tanpa ketergantungan pembayaran USD/kartu kredit. |
| 8 | **Qminder** (`qminder.com`) | Cloud QMS & Service Analytics (Global) | Cloud SaaS (berbasis jumlah user/kursi staf) | Identifikasi pengunjung rapi, pelacakan performa tiap loket/staf detail, mendukung antrian tak terbatas per hari. | Biaya per-akun operator cukup tinggi jika dikalikan 12+ loket/operator; sangat berorientasi ekosistem Apple (iPad kiosk & Apple TV). | Berjalan di **perangkat apa saja** (PC lama, Android tablet murah, Smart TV browser) dengan biaya operasional mendekati nol (hanya biaya WA). |
| 9 | **Skiplino** (`skiplino.com`) | Cloud Multi-Branch QMS (Global) | Cloud SaaS (per lokasi/produk) | Kuat untuk manajemen multi-cabang, mendukung tiket virtual maupun printer token fisik, serta memiliki survei kepuasan pasca-layanan. | Harga per cabang/tahun relatif tinggi untuk anggaran daerah; beberapa alur masih terasa kaku mengikuti pola "ambil nomor tradisional" atau butuh unduh aplikasi mobile. | Pengalaman **tanpa instal aplikasi** (*appless*) lewat Web/QR + WhatsApp dan disesuaikan spesifik untuk struktur 12 loket MPP. |
| 10 | **Wavetec** (`wavetec.com`) | Enterprise Omnichannel QMS & Signage (Global) | Enterprise Hardware + Software | Mendukung antrian WhatsApp, *digital signage* terpadu, kiosk fisik, hingga *forecasting* kunjungan berbasis AI. | Investasi awal (*CapEx*) dan biaya pemeliharaan sangat tinggi; perubahan konfigurasi sering memerlukan intervensi teknis vendor. | Ringan, mudah dipelihara oleh tim IT internal Pemda (stack PHP/MySQL standar), dan tidak mengunci instansi pada perangkat keras vendor (*vendor lock-in*). |

### Celah Paling Tajam untuk Dimenangkan Produk Anda
1. **Tidak Ada *Vendor Lock-in* & Biaya Langganan Per-Kursi/Per-Kunjungan:** Produk global (Waitwhile, Qminder, Skiplino) mahal untuk 12+ operator karena ditagih per *seat* atau kuota, sementara vendor lokal enterprise (C2000, Exaque) mengunci di pengadaan hardware mahal.
2. **Alur Inklusif (Online WA + Walk-in Lansia dalam 1 Pool):** Banyak SaaS mengasumsikan semua pemohon melek QR/HP, sementara mesin fisik tradisional membuat pemohon harus datang ke gedung dulu. Menyatukan **keduanya ke dalam 1 urutan FIFO yang adil** adalah keunggulan utama.
3. **Arsitektur Ramah Server Pemda:** Sebagian besar aplikasi modern mensyaratkan cloud publik atau server Node/Docker terbaru; aplikasi PHP 7.4 ringan yang mampu jalan di server on-premise Pemda dengan fallback jika internet/WA terganggu mengisi celah implementasi nyata di daerah.

---

## 2. Evaluasi Kelayakan Teknis (PHP 7.4 & Server On-Premise Pemda)

### A. Pemilihan Framework di PHP 7.4
PHP 7.4 sudah mencapai *End-of-Life (EOL)* sejak November 2022. Akibatnya, versi terbaru **Laravel (v10–12)** dan **CodeIgniter (v4.5+)** **tidak dapat berjalan** di PHP 7.4 karena mensyaratkan minimal PHP 8.1/8.2.

Pilihan yang **layak dan realistis** untuk 20 hari kerja di PHP 7.4:

| Opsi Stack | Kompatibilitas PHP 7.4 | Kelebihan untuk Solo Dev (20 Hari) | Kekurangan / Catatan | Rekomendasi |
| :--- | :--- | :--- | :--- | :--- |
| **Laravel 8.x** | Mendukung PHP 7.3 – 8.1 | Ekosistem lengkap (Auth, Migration, Validation, Blade, Eloquent); pengembangan CRUD & API sangat cepat jika sudah terbiasa Laravel. | Sudah EOL (Jan 2023); butuh `composer.json` dengan `platform.php: 7.4` agar tidak menarik package PHP 8; butuh perhatian saat deploy jika server tidak punya akses SSH/Composer (harus upload folder `vendor`). | **Pilihan Terbaik #1** jika Anda paling mahir Laravel dan bisa menjalankan/mengunggah `vendor` lengkap. |
| **CodeIgniter 4.4.x** | Mendukung PHP 7.4 (versi 4.4.x adalah seri terakhir sebelum 4.5 mewajibkan PHP 8.1+) | Lebih ringan secara RAM/CPU di server on-premise Pemda; struktur sederhana; deployment tanpa CLI lebih mudah dibanding Laravel. | Beberapa helper (seperti queue/auth bawaan) tidak selengkap Laravel sehingga perlu sedikit kode tambahan. | **Pilihan Terbaik #2** jika server Pemda spesifikasinya terbatas atau tanpa SSH/Composer. |
| **PHP Native + PDO / Slim 4** | Mendukung PHP 7.4 | Zero bloat, jalan di hampir semua konfigurasi Apache/Nginx lama. | Terlalu banyak boilerplate (routing, CSRF, auth, validation) yang memakan waktu 20 hari kerja. | **Tidak disarankan** untuk target MVP 20 hari. |

> **Rekomendasi Frontend:** Gunakan **Server-Rendered Blade/Views + Bootstrap 5 / Tailwind (build lokal atau CDN fallback lokal)** + **Vanilla JS / Alpine.js ringan**. Jangan membangun SPA terpisah (React/Vue build pipeline kompleks) agar tidak menggandakan waktu pengembangan & debugging dalam 20 hari.

---

### B. Analisis Risiko Teknis & Mitigasi Wajib

1. **Risiko Integrasi WhatsApp di Server On-Premise (Biaya vs Stabilitas vs Blokir)**
   * **Kondisi & Masalah:**
     * *Unofficial Gateway (Fonnte, Wablas, dll.):* Biaya flat bulanan paling hemat dan integrasinya cukup HTTP POST dari PHP 7.4. Namun, karena meniru sesi WhatsApp Web, **berisiko nomor diblokir (*banned*)** jika pola kirim dianggap spam atau sesi terputus (*disconnected*).
     * *Self-Hosted Gateway (WAHA, dll.):* Gratis lisensi dasar dan berjalan di server lokal, tetapi butuh runtime **Docker/Node.js** (sering tidak tersedia atau sulit dirawat pada server Pemda dengan akses terbatas) dan tetap memiliki risiko *banned*.
     * *Meta WhatsApp Cloud API Resmi:* Paling stabil dan aman dari blokir sepihak, bayar per percakapan kategori *Utility*. Namun memerlukan verifikasi akun Facebook/Meta Business Manager instansi Pemda dan akses webhook publik HTTPS.
   * **Mitigasi Teknis:**
     * Terapkan pola **Adapter/Interface (`WhatsAppGatewayInterface`)** sejak hari pertama agar kode inti antrian tidak terkunci ke 1 vendor (bisa mulai dengan Fonnte/Wablas untuk uji cepat, lalu pindah ke Meta Cloud API setelah akun Pemda terverifikasi tanpa mengubah logika bisnis).
     * Untuk fase MVP awal dengan keterbatasan server on-premise, **hindari alur WhatsApp 2-arah (bot balas chat)** karena membutuhkan *incoming webhook* dengan domain HTTPS publik yang sering terblokir firewall Pemda. Cukup gunakan **Outbound HTTP POST** (aplikasi mengirim tiket & panggilan keluar ke API Gateway).
     * Gunakan **nomor WA operasional khusus antrian** (jangan nomor pengaduan utama instansi), beri jeda kirim (*throttling*), dan fokus hanya pada 2–3 pesan penting per pemohon agar hemat kuota & aman dari deteksi spam.

2. **Risiko Koneksi Internet / API WhatsApp Down (Single Point of Failure)**
   * **Masalah:** Jika saat operator klik tombol "Panggil", script PHP langsung memanggil API WhatsApp secara *synchronous* dan API timeout (misal 15–30 detik), layar operator akan *hang* dan antrian loket ikut macet!
   * **Mitigasi Teknis:**
     * **Jangan pernah memblokir transaksi antrian karena pengiriman WA.** Simpan pesan ke tabel antrian pesan lokal (`wa_outbox` dengan status `PENDING`, `SENT`, `FAILED`, `retry_count`).
     * Tombol operator langsung memproses pergantian status antrian di database (< 50 ms) dan meletakkan payload notifikasi ke `wa_outbox`. Pengiriman diproses oleh **Cronjob / worker ringan setiap 5–10 detik** (atau *background trigger* non-blocking).
     * Sebagai fallback, halaman **Tiket Digital di browser HP pemohon** tetap menampilkan status antrian secara langsung tanpa bergantung pada masuknya pesan WhatsApp.

3. **Risiko *Race Condition* pada Loket dengan 2 Operator**
   * **Masalah:** Layanan dengan 2 operator (misal Meja A1 dan Meja A2) mengambil dari 1 antrian FIFO yang sama. Jika kedua operator menekan "Panggil Berikutnya" di milidetik yang bersamaan tanpa penguncian database, keduanya bisa mendapatkan nomor antrian yang sama (misal sama-sama memanggil `A-007`).
   * **Mitigasi Teknis:**
     * Wajib gunakan **Database Transaction + Pessimistic Locking (`SELECT ... FOR UPDATE`)** pada MySQL/MariaDB (engine **InnoDB**):
       1. `BEGIN TRANSACTION`
       2. `SELECT * FROM tickets WHERE service_id = ? AND queue_date = CURDATE() AND status = 'WAITING' ORDER BY seq_number ASC LIMIT 1 FOR UPDATE`
       3. `UPDATE tickets SET status = 'CALLED', counter_desk_id = ?, called_by = ?, called_at = NOW() WHERE id = ?`
       4. `COMMIT`
     * Dengan `FOR UPDATE`, panggilan kedua otomatis menunggu beberapa milidetik dan langsung mendapat `A-008`. Ini 100% native di PHP 7.4 + MySQL tanpa teknologi tambahan.

4. **Risiko Real-Time TV Display di Server Akses Terbatas (Tanpa WebSocket)**
   * **Masalah:** Menjalankan WebSocket server (`Laravel Echo Server`, `Soketi`, `Ratchet`, atau Node.js) membutuhkan port tambahan, *Supervisor/systemd* agar proses tetap hidup, dan konfigurasi reverse proxy SSL—yang sering ditolak atau sulit di server on-premise Pemda akses terbatas.
   * **Mitigasi Teknis:**
     * Gunakan **AJAX Short Polling** pada layar TV Display setiap **2–3 detik** ke endpoint JSON super ringan (`GET /api/display/state`).
     * Untuk 12 loket + beberapa TV Display, beban query 1 request per 2 detik sangat kecil (gunakan kolom terindeks `(queue_date, status)` atau simpan ringkasan state di cache file/DB).
     * Optimasi audio panggilan: Gunakan **antrean audio MP3 pre-recorded** (file *ding-dong*, huruf `A–L`, angka, dan nomor loket) via JavaScript `HTMLAudioElement` queue, alih-alih bergantung pada `SpeechSynthesis` TTS browser yang sering berbeda suaranya antar OS/TV atau gagal saat offline.

5. **Risiko Hardware Kiosk, Thermal Printer, & Tablet Meja Operator**
   * **Masalah:** PHP di server tidak bisa langsung mengontrol printer thermal USB yang tertancap di PC Kiosk lobi tanpa driver/agen lokal.
   * **Mitigasi Teknis:**
     * **Printer Thermal:** Gunakan halaman struk HTML minimalis ukuran `58mm`/`80mm` dengan CSS `@media print` dan jalankan browser Kiosk dengan flag `--kiosk --kiosk-printing` (Chrome/Edge) agar struk langsung tercetak otomatis tanpa pop-up dialog print.
     * **Tablet/Monitor Meja Operator:** Gunakan satu antarmuka web responsif (*mobile-first / tablet-friendly*) dengan tombol besar agar nyaman disentuh di tablet maupun diklik di PC meja loket.

6. **Risiko Akses Jaringan Pemohon Online (Intranet Pemda vs Publik)**
   * **Masalah:** Pemohon yang mendaftar dari rumah/jalan membutuhkan URL yang dapat diakses dari internet publik, bukan hanya IP lokal LAN gedung MPP (`192.168.x.x`).
   * **Mitigasi Teknis:**
     * Pastikan sebelum hari eksekusi, tim IT Pemda menyediakan **domain/subdomain publik + SSL (HTTPS)** yang mengarah ke server on-premise (via port forwarding/reverse proxy Diskominfo) — **atau** jika server on-premise mutlak hanya bisa diakses di LAN MPP, maka pendaftaran via HP pemohon dilakukan saat sudah terhubung ke Wi-Fi publik MPP. Hal ini harus dikonfirmasi di Hari-1 sebelum coding.

7. **Risiko Keamanan PHP 7.4 EOL**
   * **Mitigasi:** Nonaktifkan `display_errors` di production, aktifkan CSRF protection & Rate Limiting di form ambil antrian, validasi input ketat, gunakan Prepared Statements penuh, dan simpan seluruh asset CSS/JS (Bootstrap/Alpine/Audio) secara lokal di proyek (tidak bergantung CDN luar yang bisa mati).

---

## 3. Scope MVP Realistis (20 Hari Kerja / ±160 Jam)

Agar selesai tepat waktu dan siap *User Acceptance Test (UAT)* di MPP, fitur dibagi menjadi prioritas ketat berikut:

### Daftar Fitur MVP Urut Prioritas

#### Prioritas 0 — Fondasi & Alur Antrian Inti (Wajib Jalan di Hari ke-10)
1. **Manajemen Master 12 Layanan & Meja Operator:** Pengaturan 12 layanan (kode huruf `A`–`L`, nama layanan, estimasi layanan/info syarat singkat, kuota harian opsional, status aktif/tutup) dan daftar meja operator (1 layanan bisa memiliki 1 atau 2 meja operator, mis. `A1` & `A2`).
2. **Pendaftaran Antrian Online (Web/QR Pemohon):** Halaman publik tanpa login; input minimal: Pilih Layanan (lihat sisa antrian & jumlah yang sedang menunggu secara live), Nama Lengkap, dan Nomor WhatsApp (validasi format `08xx`/`628xx` + pembatasan 1 nomor WA maksimal 1 antrian aktif per layanan per hari).
3. **Kartu Tiket Digital Pemohon (Live Status):** Setelah submit, pemohon langsung diarahkan ke halaman tiket unik (berisi nomor antrian, estimasi sisa antrian di depan, status saat ini, dan tombol Refresh/auto-update).
4. **Dashboard Operator Meja Loket (Responsif Tablet & PC):**
   * Login operator & pilih meja yang ditempati (mis. Layanan A — Meja 2).
   * Tampilan antrian `WAITING` saat ini + 4 tombol aksi utama: **Panggil Berikutnya** (dengan DB Lock `FOR UPDATE`), **Panggil Ulang (Recall)**, **Mulai Layani / Selesai**, dan **Lewati (No-Show)**.
   * Kemampuan **Panggil Kembali Antrian Terlewat** (daftar ringkas pasien `SKIPPED` hari ini jika pemohon baru tiba).
5. **Mode Kiosk Walk-in + Cetak Thermal (Lansia/Tanpa HP):**
   * Halaman Kiosk layar penuh dengan 12 tombol besar layanan.
   * Sekali ketuk layanan -> langsung terbit nomor antrian masuk ke **pool FIFO yang sama** dengan antrian online -> auto-trigger cetak struk thermal 58mm/80mm (`window.print()`). Opsional tombol kecil untuk masukkan No. WA jika pemohon ingin tetap dikabari via WA.

#### Prioritas 1 — Display Ruang Tunggu & WhatsApp Gateway (Hari ke-11 s.d. 15)
6. **Layar TV Display Ruang Tunggu + Audio Panggilan:**
   * Halaman TV Fullscreen menampilkan: Nomor yang baru dipanggil (sorot besar + nama layanan + nomor meja, mis. `A-005 → LOKET A - MEJA 2`), ringkasan status 12 loket secara grid, dan running text informasi MPP.
   * Pemutar **audio panggilan otomatis** (suara bel + pengumuman nomor antrian + nomor meja dalam Bahasa Indonesia dari asset MP3 lokal).
7. **Integrasi WhatsApp Outbound + Outbox Queue:**
   * Kirim WA otomatis saat **Tiket Terbit** (berisi nomor antrian + tautan Kartu Tiket Digital).
   * Kirim WA otomatis saat **Mendekati Giliran** (misal sisa 2 antrian di depan).
   * Kirim WA otomatis saat **Nomor Dipanggil** (menyebutkan nomor antrian dan meja loket tujuan).
   * Tabel `wa_outbox` + worker/cron pengirim asinkron agar antrian tidak pernah macet saat API WA lambat/error.

#### Prioritas 2 — Operasional Admin, Laporan, & Keamanan (Hari ke-16 s.d. 20)
8. **Dashboard Admin / Kepala MPP:**
   * Monitoring live seluruh 12 loket (jumlah menunggu, sedang dilayani, selesai, dilewati).
   * Pengaturan jam buka/tutup pendaftaran online harian, status libur/tutup per layanan, dan monitor log kegagalan `wa_outbox` dengan tombol *Resend*.
9. **Laporan Rekapitulasi Harian & Export CSV/Excel:** Jumlah pengunjung per layanan (Online vs Walk-in), rata-rata waktu tunggu, rata-rata waktu layanan per operator/meja, dan jumlah *no-show*.
10. **Pengujian Beban, Simulasi Konkurensi 2 Operator, & Uji Perangkat Fisik:** Uji coba langsung di jaringan lokal Pemda, TV Display, tablet operator, dan printer thermal 58mm/80mm.

---

### Fitur yang Sengaja Ditunda (Out-of-Scope MVP / Fase 2)
Agar jadwal 20 hari tidak jebol, fitur berikut **jangan dikerjakan di MVP**:
* ❌ **Bot WhatsApp 2-Arah** (ambil nomor atau tanya-jawab lewat membalas chat WA).
* ❌ **Booking Jadwal / Slot Jam H-1** (sesuai keputusan, MVP murni real-time hari-H).
* ❌ **Verifikasi OTP WhatsApp & Upload Berkas/KTP/NIK** (cukup rate-limit IP/Nomor WA).
* ❌ **Transfer Antrian Antar Loket** (jika salah pilih loket di MVP, cukup tandai selesai/batal lalu ambil ulang di Kiosk/Web).
* ❌ **Aplikasi Mobile Native (Android/iOS)** untuk operator atau pemohon.
* ❌ **Survei Kepuasan Masyarakat (IKM) terintegrasi** (bisa ditambahkan di Fase 2 lewat tautan di pesan WA setelah status `DONE`).

---

### Roadmap Eksekusi 20 Hari Kerja (Solo Developer)

| Hari Kerja | Fokus Pengerjaan | Deliverable Terukur |
| :--- | :--- | :--- |
| **Hari 1–2** | Validasi akses server Pemda (PHP 7.4, MySQL, Cron, HTTPS/LAN), setup repo/framework (Laravel 8 / CI 4.4), desain skema DB & migration. | Database siap, repo jalan di PHP 7.4, kepastian endpoint publik/LAN & pilihan WA Gateway. |
| **Hari 3–5** | Modul Auth Admin/Operator, CRUD 12 Layanan & Meja Operator (1 atau 2 meja per layanan), logika antrian inti dengan transaksi `FOR UPDATE`. | Operator bisa login, pilih meja, dan simulasi 2 operator memanggil tanpa bentrok nomor. |
| **Hari 6–8** | Halaman Web/QR Pemohon, Kartu Tiket Digital Live, dan Mode Kiosk Walk-in + desain CSS cetak struk thermal 58mm/80mm. | Alur ambil nomor Online & Walk-in masuk ke pool FIFO yang sama dan struk tercetak rapi. |
| **Hari 9–11** | Dashboard Operator (layout responsif tablet/PC: Panggil, Recall, Layani/Selesai, Skip, Re-call yang terlewat) + QR Code generator untuk poster MPP. | Operator nyaman mengoperasikan loket lewat PC maupun tablet tanpa bug status. |
| **Hari 12–14** | Halaman TV Display ruang tunggu (polling 2–3 detik) + sistem antrean audio MP3 panggilan (bel + huruf + angka + meja). | TV Display live memperbarui nomor & membunyikan suara panggilan berurutan tanpa bertabrakan. |
| **Hari 15–16** | Integrasi `WhatsAppGatewayInterface`, tabel `wa_outbox`, cron/worker pengirim, serta 3 template pesan (Tiket, Pengingat Sisa 2, Panggilan). | Pesan WA terkirim otomatis tanpa memperlambat klik operator; fallback tetap aman jika API mati. |
| **Hari 17–18** | Dashboard Admin Monitoring Live, pengaturan jam buka/tutup otomatis, kontrol log WA, dan Export Laporan CSV harian/bulanan. | Admin bisa memantau 12 loket dan mengunduh rekap layanan. |
| **Hari 19–20** | Deployment ke server on-premise Pemda, setting Chrome Kiosk silent-print, uji coba langsung dengan operator & staf MPP, perbaikan bug. | Sistem berjalan di server MPP dan siap *soft-launch*. |

---

## 4. Usulan Flow Bisnis yang Cocok (End-to-End)

Alur bisnis berikut dirancang agar adil antara pemohon online (HP/WA) dan pemohon walk-in (lansia/tanpa HP), serta tidak membuat loket menganggur saat ada pemohon yang terlambat datang.

```mermaid
flowchart TD
    Start(["Pemohon Ingin Mengurus Layanan MPP"]) --> CheckType{"Punya HP / Akses Online?"}
    
    CheckType -- "Ya (Dari Rumah / Scan QR di MPP)" --> WebForm["Buka Web Antrian -> Pilih 1 dari 12 Layanan -> Isi Nama & No. WA"]
    CheckType -- "Tidak / Lansia (Walk-in di Lobi)" --> Kiosk["Pilih Layanan di Kiosk Lobi -> Cetak Struk Thermal Otomatis"]
    
    WebForm --> QueuePool["Masuk Pool Antrian FIFO Layanan (Status: WAITING)"]
    Kiosk --> QueuePool
    
    WebForm --> TicketPage["Tampil Kartu Tiket Digital + Kirim WA Konfirmasi Tiket"]
    
    QueuePool --> OperatorCall["Salah satu Operator di Layanan tsb (Meja 1 atau Meja 2) klik Panggil Berikutnya"]
    OperatorCall --> LockDB["DB Lock Memilih Nomor Terkecil -> Status: CALLED (Catat Meja 1 / Meja 2)"]
    
    LockDB --> NotifyAll["TV Display + Audio Bunyi + Kirim WA Panggilan + Kirim WA Pengingat ke Antrian +2 di belakang"]
    
    NotifyAll --> WaitArrival{"Pemohon Hadir di Meja dalam Batas Waktu?"}
    WaitArrival -- "Ya" --> Serving["Operator klik Mulai Layani (SERVING) -> Selesai (DONE)"]
    WaitArrival -- "Belum Muncul" --> Recall["Operator klik Panggil Ulang (Maks 2-3x)"]
    Recall --> WaitLate{"Hadir setelah Panggil Ulang?"}
    WaitLate -- "Ya" --> Serving
    WaitLate -- "Tidak" --> Skip["Operator klik Lewati (SKIPPED) -> Panggil Nomor Berikutnya"]
    
    Skip --> LateCome{"Pemohon Datang Terlambat di Hari yang Sama?"}
    LateCome -- "Ya, Lapor ke Petugas/Meja" --> Reactivate["Operator/Admin Aktifkan Ulang dari Daftar Terlewat -> Disisipkan setelah 1-2 antrian"]
    Reactivate --> OperatorCall
```

### Aturan Bisnis Detail & Penanganan Kasus Khusus (*Edge Cases*)

1. **Penomoran & Kapasitas 2 Operator dalam 1 Layanan:**
   * Setiap dari 12 layanan memiliki **1 huruf kode unik** (`A` s.d. `L`) dan **1 urutan nomor harian** (`A-001`, `A-002`, dst. direset tiap pukul 00:00).
   * Jika Layanan `A` punya 2 operator (Meja A1 dan Meja A2), pemohon **tidak memilih meja**. Keduanya mengambil dari pool `A` secara bergantian.
   * Saat dipanggil, sistem menempelkan identitas meja pada panggilan (contoh TV & WA: **"Nomor A-005, silakan menuju Loket A - Meja 2"**).

2. **Pencegahan Antrian Fiktif (Spam) Online Tanpa OTP Mahal:**
   * Pendaftaran online hanya dibuka pada **jam operasional yang ditentukan** (misal 07.30–14.30 WITA) agar tidak ada yang mengambil nomor tengah malam.
   * **Aturan 1 WA = 1 Tiket Aktif per Layanan:** Jika nomor `0812xxx` masih memiliki tiket berstatus `WAITING` atau `CALLED` di Layanan `A`, sistem menolak pembuatan nomor baru dan langsung menampilkan tiket aktifnya kembali.
   * Tambahkan *rate limit* berbasis IP/session untuk mencegah bot di form web.

3. **Mekanisme Pengingat Berantai (*Pre-Call Alert*) via WhatsApp:**
   * Pemohon online sering tidak berada tepat di depan loket. Saat nomor `A-005` dipanggil, sistem secara otomatis mengecek urutan antrian ke-2 setelahnya (`A-007`) dan mengirim pesan WA:
     > *"Info Antrian MPP: Saat ini dipanggil A-005. Nomor Anda A-007 (2 antrian lagi). Mohon bersiap mendekat ke area Loket A."*
   * Hal ini memberi waktu ±5–10 menit bagi pemohon untuk berjalan ke area loket sebelum nomornya benar-benar dipanggil, sehingga angka keterlambatan turun drastis.

4. **Aturan Panggil Ulang (*Recall*), Lewati (*Skip*), & Kebijakan Terlambat:**
   * **Batas Panggil Ulang:** Operator memanggil hingga maksimal 2–3 kali dengan jeda ~1–2 menit.
   * **Lewati (`SKIPPED`):** Jika tidak hadir, operator klik *Lewati* agar loket tetap melayani antrian berikutnya dan tidak membuat penumpukan.
   * **Kebijakan Manusiawi untuk Terlambat:** Pemohon publik yang terlambat sedikit sebaiknya tidak disuruh mengulang dari nomor paling buntut (memicu komplain). Di dashboard operator/admin, sediakan tab kecil **"Antrian Terlewat Hari Ini"**. Jika pemohon datang dan melapor dalam hari yang sama, operator cukup klik **Panggil Sekarang** (saat meja kosong) atau **Sisipkan ke Antrian Berikutnya** (dengan aturan misal maksimal terlambat 1 jam atau selama layanan masih buka).

5. **Alur Khusus Walk-in & Lansia (Inklusivitas):**
   * Di lobi MPP tersedia 1 unit Kiosk (PC/Tablet touchscreen + Printer Thermal) dan dibantu petugas front-office/duta layanan bila perlu.
   * Pemohon lansia tanpa HP cukup memilih 1 dari 12 ikon layanan -> struk kertas langsung keluar bertuliskan nomor antrian, estimasi sisa antrian di depan, dan jam ambil -> duduk di ruang tunggu dan melihat TV Display / mendengar panggilan suara.
   * Jika pemohon walk-in membawa HP, petugas/pemohon bisa mengetikkan nomor WA di Kiosk (opsional) atau cukup scan QR kode layanan untuk daftar dari HP sendiri.

6. **Integrasi Perangkat Meja Operator (Tablet/Monitor Kecil):**
   * Meja operator tidak memerlukan aplikasi khusus. Tablet/monitor kecil di meja cukup membuka URL Dashboard Operator (mode *bookmark / PWA Add to Home Screen*).
   * Antarmuka operator dirancang dengan tombol kontras tinggi dan ukuran besar agar cukup **1 ketuk ("Panggil Berikutnya")** untuk menjalankan seluruh proses: penguncian DB, pembaruan TV Display, bunyi audio ruang tunggu, dan penjadwalan notifikasi WhatsApp.
