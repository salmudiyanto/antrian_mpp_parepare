# PRD & Rekomendasi Stack: Sistem Antrian Online MPP Kota Parepare

**Versi:** 1.7 (cetak struk kiosk dua jalur: Chrome `--kiosk-printing` dan ESC/POS lewat `print_jobs`; lihat 6.5, 4.13). 1.6: (alur pendaftaran online dikoreksi: mendaftar menghasilkan **QR**, nomor antrean terbit saat QR dipindai di kiosk; lihat 4.12, F1, user story). 1.5: (menyelaraskan dokumen dengan aplikasi yang sudah dibangun: kunci alamat kiosk 4.10, definisi laporan 4.11, perilaku worker WA di 4.5, status implementasi 7b, keputusan 11-15). Sebelumnya 1.4: media pengumuman TV yang diunggah admin; lihat F3, F5, 4.9. Sebelumnya 1.3: peran pelapor `pimpinan` dan `kepala_mpp`; jam istirahat hanya menjeda panggilan; nama pemohon kiosk diisi petugas; lihat 4.3, 4.7-4.8. Basis: `product_researcher.md`.
**Catatan:** Angka target dan biaya adalah usulan/estimasi. Verifikasi sebelum dijadikan komitmen.

## 0. Fakta & Batasan Terkonfirmasi

| Hal | Kondisi | Dampak |
|---|---|---|
| Skill | Sangat fasih Laravel 8; belum pernah DB locking & cetak thermal via browser | Laravel 8 dipilih. Dua hal baru itu di-*spike* di Hari 1-2 |
| Database server | **MariaDB 10.1.37** (tanpa `SKIP LOCKED`, tanpa JSON, tanpa window function/CTE) | Locking pakai `SELECT ... FOR UPDATE` pada 1 baris state per layanan (lihat 4.2) |
| Server OS & PHP | **Windows Server 2012 R2, PHP 7.3.0** (PHP 7.4 tidak tersedia) | Laravel 8 masih mendukung PHP ^7.3, jadi tetap jalan; kode wajib bebas sintaks PHP 7.4+ (lihat 6.2b). Worker memakai Task Scheduler |
| Akses server | Langsung + Remote Desktop; domain + HTTPS tersedia | Pendaftaran online dari HP publik bisa jalan |
| WhatsApp | Meta Cloud API resmi tidak bisa (butuh SIUP) | Pakai gateway tidak resmi; WA diperlakukan sebagai *nilai tambah*, bukan jalur kritis |
| Hardware | Kiosk PC AIO + printer iWare XS-80 (USB, 80mm); PC AIO + TV biasa untuk display; 12 laptop di loket | 100% browser-first (Chrome/Edge) |
| Timeline | 20 hari kerja, tanpa tenggat tetap dan tanpa pihak penyetuju | Tidak ada blocker eksternal, tapi tetap sisakan buffer |
| Kebijakan | Ada jalur prioritas (Lansia, Disabilitas, Ibu Hamil); jam & hari layanan **per layanan berbeda**; jumlah layanan bisa bertambah | Layanan, jadwal, dan prioritas harus **data-driven**, bukan hard-coded 12 |

## 1. Fitur Inti MVP (5)

| # | Fitur | Isi |
|---|---|---|
| F1 | Pendaftaran Online (QR) + Penerbitan Tiket di Kiosk & Tiket Digital Live | Form publik menghasilkan **QR**; nomor terbit saat QR **dipindai di kiosk** (4.12); kiosk dinamis (tombol sesuai layanan aktif), tombol **Prioritas**, cetak 80mm otomatis, validasi jadwal per layanan |
| F2 | Dashboard Operator | Login, pilih loket, Panggil Berikutnya (lock), Recall, Mulai/Selesai, Lewati, Terlewat, verifikasi prioritas |
| F3 | TV Display + Audio | Nomor dipanggil + loket, grid layanan dinamis, antrean audio MP3 lokal, polling 2-3 detik, **area media pengumuman 16:9 (gambar/video dari admin)** |
| F4 | Notifikasi WhatsApp via Outbox | 3 pesan (tiket, sisa 2, dipanggil), `wa_outbox`, worker, retry, **tidak pernah memblokir antrian** |
| F5 | Admin | CRUD layanan/loket/**jadwal per layanan + hari libur**, aturan prioritas, **unggah & atur playlist pengumuman TV**, monitor live, log WA + Resend, rekap harian CSV |

## 2. User Story

**F1**
- Sebagai pemohon online, saya mau memilih layanan yang sedang buka dan mengisi nama + nomor WA, lalu menerima **QR** yang saya pindai di kiosk MPP untuk mendapat nomor antrean, supaya data saya sudah terisi dan saya tidak perlu mengetik apa pun di kiosk.
- Sebagai pemohon online, setelah QR saya dipindai, saya mau melihat posisi antrian saya secara live, supaya saya tahu kapan harus mendekat ke loket.
- Sebagai lansia/pemohon tanpa HP, saya mau menyentuh satu tombol di kiosk dan menerima struk, supaya saya bisa antre tanpa HP.
- Sebagai lansia, penyandang disabilitas, atau ibu hamil, saya mau mengambil nomor prioritas, supaya saya tidak menunggu terlalu lama.
- Sebagai pemohon, saya mau layanan yang sedang tutup terlihat jelas beserta jam bukanya, supaya saya tidak salah datang.
- Sebagai pemohon, saya mau tetap bisa mengambil nomor saat jam istirahat dan melihat kapan loket kembali memanggil, supaya saya tidak perlu datang ulang.

**F2**
- Sebagai operator, saya mau satu tombol "Panggil Berikutnya", supaya nomor langsung tampil di TV dan berbunyi.
- Sebagai operator di layanan 2 loket, saya mau sistem menjamin tidak ada nomor yang terpanggil ganda, supaya tidak ada dua pemohon di dua loket dengan nomor sama.
- Sebagai operator, saya mau memanggil ulang, melewati, dan mengaktifkan kembali nomor terlewat, supaya loket tidak menganggur dan pemohon terlambat tetap dilayani.
- Sebagai operator, saya mau menurunkan tiket prioritas yang tidak memenuhi syarat menjadi reguler, supaya jalur prioritas tidak disalahgunakan.
- Sebagai petugas loket, saya mau mengisi nama pemohon walk-in di dashboard saat melayani (kiosk tanpa keyboard), supaya data laporan lengkap dan tiket tidak bisa diselesaikan tanpa nama.
- Sebagai petugas loket, saya mau **menutup penerbitan nomor antrian untuk layanan loket saya sendiri** (dengan alasan singkat, mis. kuota penuh, istirahat, kendala sistem), supaya tidak ada pemohon baru yang mengambil nomor saat loket tidak sanggup melayani.
- Sebagai petugas loket, saya mau **membuka kembali penerbitan nomor** untuk loket saya sendiri, supaya pemohon bisa mengambil nomor lagi begitu loket siap, tanpa menghubungi admin.
- Sebagai petugas loket, saya mau **menutup loket saya sementara (istirahat)** tanpa menutup layanan, supaya rekan di loket lain tetap melayani dan nomor tidak dipanggil ke loket kosong.
- Sebagai petugas loket, saya mau **tidak bisa membuka atau menutup loket layanan lain**, supaya tidak ada gangguan antar loket.

**F3**
- Sebagai pemohon di ruang tunggu, saya mau melihat dan mendengar nomor beserta loket tujuan, supaya tidak terlewat.
- Sebagai kepala MPP, saya mau TV menampilkan status semua loket aktif, supaya beban layanan terlihat.
- Sebagai pemohon di ruang tunggu, saya mau melihat gambar atau video pengumuman/informasi di TV selama menunggu, tanpa mengganggu nomor yang sedang dipanggil.

**F4**
- Sebagai pemohon, saya mau dikabari WA saat tiket terbit, saat tinggal 2 antrian, dan saat dipanggil, supaya saya bisa menunggu di luar ruangan.
- Sebagai operator, saya mau klik "Panggil" tetap cepat walau WA mati, supaya antrian tidak berhenti.

**F5**
- Sebagai admin, saya mau menambah layanan baru dan mengatur kode, loket, hari, dan jam layanannya tanpa developer, supaya perubahan operasional tidak menunggu rilis.
- Sebagai admin, saya mau mengatur hari libur/tutup khusus per layanan, supaya pendaftaran tertutup otomatis.
- Sebagai admin, saya mau **melihat siapa yang menutup/membuka loket, kapan, dan alasannya, serta bisa membuka/menutup loket mana pun**, supaya ada jejak audit dan saya bisa mengoreksi jika petugas lupa membuka.
- Sebagai admin, saya mau **mengunggah gambar/video pengumuman, mengatur urutan, lama tayang, jadwal tayang, dan menyalakan/mematikannya**, supaya informasi di TV ruang tunggu bisa diganti tanpa developer.
- Sebagai admin, saya mau melihat WA gagal dan mengirim ulang, supaya tidak ada pemohon yang terlewat diberi tahu.
- Sebagai admin, saya mau mengatur jam buka dan **jam istirahat tetap** (default 12.00-13.00) tiap layanan per hari, supaya panggilan otomatis dijeda selama istirahat sementara pemohon tetap bisa mengambil nomor.
- Sebagai admin, saya mau menetapkan peran pengguna (admin, petugas loket, pimpinan loket, kepala MPP) dan layanan yang boleh dilihat tiap pimpinan, supaya akses laporan sesuai wewenang.
- Sebagai **pimpinan loket**, saya mau melihat laporan layanan yang saya pimpin (jumlah pemohon, online vs walk-in, prioritas, rata-rata waktu tunggu dan layanan, no-show, per operator/loket) dan mengunduhnya sebagai CSV, supaya saya bisa mengevaluasi kinerja loket saya tanpa melihat loket lain.
- Sebagai **pimpinan loket**, saya mau memantau antrian layanan saya secara live (hanya baca), supaya saya tahu beban kerja tanpa mengganggu petugas.
- Sebagai **kepala MPP**, saya mau melihat laporan seluruh layanan beserta perbandingan antar layanan dan mengunduh rekap (online vs walk-in, prioritas, rata-rata tunggu & layanan, no-show), supaya ada data evaluasi untuk pelaporan.
- Sebagai **kepala MPP**, saya mau memantau semua loket secara live (hanya baca), supaya saya melihat kondisi MPP tanpa mengubah operasional.

## 3. Di Luar Scope MVP (Eksplisit)
- Bot WA 2 arah dan *incoming webhook*
- Meta WhatsApp Cloud API resmi (terblokir syarat dokumen)
- Booking jadwal/slot H-1
- OTP, input NIK, upload berkas
- Transfer antrian antar loket
- Aplikasi native Android/iOS
- Survei IKM
- Integrasi MPP Digital/SIAK/sistem lain
- WebSocket/push real-time (diganti polling)
- Multi-lokasi/multi-tenant
- Verifikasi prioritas otomatis (KTP/dokumen); verifikasi hanya visual oleh petugas/operator
- Input nama atau nomor WA di kiosk (kiosk tanpa keyboard; nama diisi petugas loket)
- Rekap/laporan untuk petugas loket (hanya pimpinan, kepala MPP, dan admin)
- Prediksi waktu tunggu, dashboard grafis, laporan bulanan otomatis
- Pembayaran/retribusi
- Upgrade MariaDB server production (bukan bagian proyek ini)

## 4. Aturan Bisnis Kunci

### 4.1 Prioritas
- Kategori: `LANSIA`, `DISABILITAS`, `IBU_HAMIL`. Tiket prioritas memakai nomor urut yang sama dengan reguler (mis. `A-007`) dengan penanda ★ di struk, TV, dan dashboard.
- **Default yang diusulkan:** tiket prioritas hanya bisa diambil lewat **kiosk (didampingi petugas)**. Pendaftaran online hanya reguler, agar tidak mudah disalahgunakan. Operator bisa menurunkan tiket menjadi reguler. *(Perlu keputusan Anda, lihat bagian 8.)*
- **Aturan panggil:** prioritas lebih dulu, dengan *starvation guard*: setelah **3 panggilan prioritas berturut-turut**, 1 reguler dipanggil jika ada yang menunggu. Angka 3 dapat diatur per layanan.

### 4.2 Penguncian untuk MariaDB 10.1 (tanpa SKIP LOCKED)
Gunakan tabel `service_day_state (service_id, queue_date, last_seq, consecutive_priority)`, 1 baris per layanan per hari.
1. `BEGIN`
2. `SELECT ... FROM service_day_state WHERE service_id=? AND queue_date=? FOR UPDATE` (semua operator layanan itu antre di baris ini)
3. Ambil kandidat tiket sesuai aturan 4.1, `UPDATE` jadi `CALLED` + loket, perbarui `consecutive_priority`
4. `COMMIT`

Penerbitan tiket memakai baris yang sama untuk menaikkan `last_seq`, ditambah `UNIQUE(service_id, queue_date, seq)` sebagai pengaman kedua. Tidak butuh `SKIP LOCKED`; skalanya hanya ratusan tiket per hari.

### 4.3 Jadwal per Layanan
- Tabel `service_schedules (service_id, weekday, open_time, close_time)` dan `service_closures (service_id, date, reason)`.
- Pendaftaran online dan kiosk hanya aktif jika layanan sedang buka. **Tidak ada cutoff otomatis (keputusan final):** tiket baru berhenti terbit ketika petugas loket menekan **Tutup Nomor** (lihat 4.3b). Jam tutup di jadwal tetap menjadi batas pengaman: jika petugas lupa menekan tombol, penerbitan otomatis tertutup pada jam tutup layanan.
- Tiket yang sudah terbit tetap dilayani sampai selesai, atau ditutup otomatis/manual oleh admin saat jam tutup.
- **Jam istirahat tetap (default 12.00-13.00 untuk semua layanan, bisa diubah per layanan):** selama istirahat **pemohon tetap boleh mengambil nomor**, tetapi tombol Panggil dinonaktifkan; tiket yang sudah `CALLED`/`SERVING` boleh diselesaikan. Kiosk dan form online menampilkan "Istirahat sampai 13.00, nomor tetap bisa diambil". Jika petugas perlu meninggalkan loket di luar istirahat, gunakan Tutup Loket dengan alasan "Keluar loket".
- Semua waktu memakai **WITA (Asia/Makassar)**. Tanggal antrian dihitung di aplikasi, bukan `CURDATE()` server.

### 4.3b Buka/Tutup Nomor Antrian oleh Petugas Loket
Ada dua kontrol berbeda, supaya tidak tertukar:

| Kontrol | Efek | Siapa |
|---|---|---|
| **Tutup Nomor** (penerbitan layanan) | Online dan kiosk berhenti menerbitkan tiket **baru** untuk layanan itu. Tiket yang sudah `WAITING` tetap dilayani | Operator yang ditugaskan di layanan itu, atau admin |
| **Tutup Loket** (istirahat) | Loket itu tidak bisa memanggil dan tidak muncul sebagai loket aktif. Penerbitan nomor tidak berubah | Operator pemilik loket, atau admin |

Aturan:
- **Hak akses:** operator hanya bisa mengubah layanan yang ditugaskan padanya (tabel `operator_services`); admin bisa semuanya.
- **Status efektif "bisa ambil nomor"** = jadwal layanan sedang buka (jam istirahat tidak menghalangi) **DAN** tidak ditutup manual **DAN** jam tutup jadwal belum lewat. Operator tidak bisa membuka di luar jadwal; itu wewenang admin.
- **Layanan 2 loket:** Tutup Nomor berlaku untuk seluruh layanan (satu kunci bersama), sehingga operator mana pun di layanan itu bisa menutup atau membuka, dan keduanya melihat statusnya. Aplikasi menampilkan siapa yang menutup.
- **Tutup Loket saat ada tiket `CALLED`/`SERVING`:** ditolak sampai tiket diselesaikan atau dilewati. Jika semua loket suatu layanan ditutup sementara tiket `WAITING` masih ada, tampilkan peringatan (tidak diblokir).
- **Konfirmasi dan alasan:** tombol tutup meminta konfirmasi dan alasan (pilihan: Istirahat, Keluar loket, Kuota penuh, Kendala sistem, Lainnya). Semua tercatat di `queue_control_logs` (siapa, kapan, aksi, alasan).
- **Reset harian:** penutupan manual otomatis hilang di hari berikutnya, dan status kembali mengikuti jadwal.
- **Tampilan:** kiosk menonaktifkan tombol dengan label "Ditutup sementara"; form online menampilkan pesan yang sama; TV menampilkan status per loket. Pemohon yang sudah punya tiket tidak terpengaruh.
- **Konkurensi:** perubahan status dibaca di dalam transaksi penerbitan tiket (baris `service_day_state` yang sama), sehingga tiket tidak bisa lolos terbit sesaat setelah penutupan.

### 4.4 Layanan Dinamis
- Kode layanan 1-2 huruf unik (A-Z, dst.), tidak hard-coded. Kiosk, TV, dan dashboard membangun grid dari data layanan aktif (grid kiosk otomatis menyesuaikan jumlah tombol).
- Audio: file huruf A-Z + angka + "loket" + nomor loket; layanan baru tidak butuh rekaman baru.

### 4.5 WhatsApp Tidak Resmi
- Wajib lewat `WhatsAppGatewayInterface`. Gunakan **nomor khusus antrian**, throttling, dan hanya 3 jenis pesan.
- **Perilaku worker (terimplementasi):** `php artisan wa:work` memproses `wa_outbox` dengan klaim atomik (dua worker tidak mengirim pesan yang sama). Gagal sementara (gateway sibuk, HTTP 429/5xx, koneksi gagal) dicoba ulang setelah 30 detik lalu 2 menit, maksimal 3 percobaan; gagal permanen (token ditolak, pesan ditolak, `status:false`) langsung `FAILED`. **Pesan basi tidak dikirim:** lewat batas sejak jatuh tempo (CALLED 10 menit, NEAR_TURN 15 menit, TICKET_ISSUED 120 menit) ditandai `FAILED` dengan alasan "Kedaluwarsa". Gateway bawaan **nonaktif** (`settings.wa_gateway = null`): pesan menunggu dan tidak dikirim sampai admin mengaktifkannya. URL, token, dan bentuk permintaan gateway HTTP ada di `.env` (`WA_GATEWAY_*`), bukan di database. Admin memantau di halaman **Log WhatsApp** (hitungan hari ini, penyaring status, nomor tersamar) dan menekan **Kirim ulang** pada pesan yang gagal. `php artisan wa:test 08xx` menguji gateway dan TLS keluar tanpa melewati outbox.
- **Risiko diterima:** nomor bisa diblokir atau sesi terputus. Mitigasi: halaman Tiket Digital, TV, dan audio tetap menjadi jalur utama; WA hanya tambahan. Jika nomor terblokir, ganti nomor tanpa mengubah kode.
- Kalau mau mencoba jalur resmi nanti, cek ke Meta Business apakah dokumen instansi lain (mis. SK pembentukan, NPWP) bisa diterima. Saya tidak bisa memastikan hal ini; verifikasi langsung ke Meta.

### 4.7 Peran & Hak Akses
| Peran | Cakupan | Hak |
|---|---|---|
| Admin | Semua | Semua fitur, override buka/tutup, kelola pengguna dan jadwal, semua laporan |
| Petugas loket (`operator`) | Layanan yang ditugaskan | Dashboard operator, Tutup/Buka Nomor dan Loket layanannya |
| Pimpinan loket (`pimpinan`) | **Hanya** layanan yang ditetapkan admin | Hanya baca: laporan + monitor live layanannya, ekspor CSV |
| Kepala MPP (`kepala_mpp`) | Semua layanan | Hanya baca: laporan semua layanan + perbandingan, monitor live semua loket, ekspor CSV |

Pembatasan cakupan ditegakkan di server (policy/scope), bukan hanya menyembunyikan menu. Nomor WA di laporan ditampilkan tersamar untuk pimpinan loket; kepala MPP dan admin melihat penuh. Petugas loket tidak mendapat akses laporan/rekap.

### 4.8 Data Pemohon untuk Laporan
Nama pemohon **wajib** agar laporan lengkap. Online: wajib di form. Kiosk (tidak punya keyboard): tiket terbit tanpa nama dan tanpa nomor WA, lalu **petugas loket mengisi nama** dan tiket tidak dapat diselesaikan sebelum nama terisi. Konsekuensi: pemohon walk-in tidak menerima notifikasi WA dan mengandalkan TV serta audio.

### 4.9 Media Pengumuman TV
- Format: JPG/PNG/WebP dan MP4 (H.264). Batas unggah usulan: gambar 5 MB, video 50 MB (selaraskan dengan `upload_max_filesize`/`post_max_size` PHP).
- Gambar tayang 10 detik (bisa diatur per item); video diputar sampai selesai dan **tanpa suara**, supaya tidak menabrak suara panggilan.
- Rasio 16:9 ditampilkan utuh (letterbox, tidak dipotong). Playlist berulang; hanya item aktif dan dalam jendela tayang yang diputar.
- Playlist kosong: area menampilkan jam layanan hari ini.
- Panggilan baru tidak menghentikan media; kolom "Sedang dipanggil" terpisah dari area media.
- Hanya `admin` yang mengelola. Pengumuman berlaku untuk semua layanan (tidak per layanan) di MVP. Tambahan kerja ± 1-1,5 hari, dikerjakan bersama TV (Hari 12-14).

### 4.12 Pendaftaran Online dengan QR (alur resmi)
- **Mendaftar di web tidak mengambil nomor.** Pemohon memilih layanan yang sedang dapat menerbitkan nomor, mengisi nama dan WA, lalu menerima halaman **QR pendaftaran**. Belum ada nomor, belum masuk antrean, belum ada pesan WA.
- **Nomor terbit saat QR dipindai di kiosk.** Kiosk memiliki pemindai QR; setelah dipindai, nomor terbit lewat jalur yang sama dengan kiosk biasa (jadwal, Tutup Nomor, satu WA satu tiket aktif, penguncian baris), struk tercetak, tiket bersumber `online` dengan nama dan WA dari pendaftaran, dan pesan WA "tiket terbit" dikirim saat itu. **Urutan antrean mengikuti waktu pemindaian (kedatangan di MPP), bukan waktu mendaftar**, sehingga pendaftaran dari rumah tidak menyerobot antrean.
- **QR sekali pakai dan berlaku di hari yang sama** sampai jam tutup layanan (`expires_at`). Isi QR: `MPP` + 32 karakter acak (huruf besar/angka); dipindai tanpa peka huruf besar-kecil (Caps Lock pemindai). QR terpakai/kedaluwarsa/tidak dikenal ditolak dengan pesan jelas di layar kiosk. Bila layanan sedang ditutup saat dipindai, pendaftaran tetap berlaku untuk dicoba lagi sampai kedaluwarsa.
- **Satu WA = satu pendaftaran aktif atau satu tiket aktif per layanan.** Pendaftaran ganda dari perangkat yang sama diarahkan kembali ke QR yang ada; dari perangkat lain ditolak (mencegah orang lain mematikan QR). Batas pendaftaran per jam per IP: `online_rate_limit_per_hour`.
- Halaman QR memeriksa status tiap 4 detik dan **otomatis berubah menjadi tiket digital** setelah QR dipindai.
- **Perangkat keras:** kiosk adalah PC AIO, QR dibaca oleh **kamera bawaan AIO** lewat peramban (pustaka jsQR di sisi klien; gambar tidak dikirim ke server). Kamera menyala otomatis di layar awal kiosk dengan pratinjau kecil; QR yang cocok pola `MPP` + 32 karakter langsung dikirim ke server. Peramban hanya mengizinkan kamera pada **HTTPS atau localhost**; bila kiosk diakses lewat HTTP LAN, Chrome kiosk dijalankan dengan `--unsafely-treat-insecure-origin-as-secure` dan `--use-fake-ui-for-media-stream` (lihat `deploy/chrome-kiosk.bat.example`). Pemindai USB tetap diterima sebagai cadangan.
- **Kiosk memakai alamat IP lokal (LAN) server**, bukan alamat publik, sehingga tetap berfungsi bila akses internet server terputus: kiosk, TV, dan operator hanya butuh jaringan lokal (semua aset berasal dari server, tanpa CDN). Konsekuensinya alamat `http://IP` bukan konteks aman bagi peramban, sehingga kamera hanya jalan dengan flag Chrome `--unsafely-treat-insecure-origin-as-secure=http://IP-SERVER` dan `--use-fake-ui-for-media-stream` (sudah ada di `deploy/chrome-kiosk.bat.example`). Server wajib berIP tetap. Pesan WhatsApp tetap mengantre di `wa_outbox` selama internet putus dan terkirim setelah pulih (pesan "tiket terbit" kedaluwarsa 120 menit); web pemohon (pendaftaran online) tidak dapat diakses publik selama internet putus, tetapi kiosk tetap menerbitkan nomor.
- Tidak ada perubahan untuk prioritas: tetap hanya di kiosk bersama petugas.

### 4.13 Cetak Struk Kiosk: Dua Jalur
Dialog cetak peramban tidak boleh tampil di kiosk. Ada dua jalur, dipilih lewat penanda pada alamat kiosk:
- **Jalur Chrome:** Chrome dibuka dengan `deploy/chrome-kiosk.bat` (flag `--kiosk-printing`, alamat memuat `&cetak=chrome`). Halaman tiket memanggil `window.print()` sekali per tiket; struk berasal dari CSS `.receipt`. Tidak ada pekerjaan cetak di server.
- **Jalur ESC/POS (bawaan bila penanda tidak ada):** tiket terbit lalu server membuat satu baris `print_jobs` (UNIQUE per tiket). Pekerja `php artisan kiosk:print-work` di PC kiosk mengambilnya secara atomik dan mengirim perintah ESC/POS langsung ke printer (`KIOSK_PRINTER_DRIVER=network` ke `IP:9100`, atau `windows` lewat nama printer). Halaman tiket tidak memanggil `window.print()`. Library: `mike42/escpos-php` ^4.0 (v5 butuh PHP 8.2); butuh ekstensi `intl` dan `zlib`.
- **Isi struk satu sumber:** `App\Support\Receipt`. Teks dan urutan baris sama di kedua jalur; yang berbeda hanya tampilan (CSS vs perintah printer).
- **Ketahanan:** maksimum 3 percobaan (jeda 5 dan 15 detik); pekerjaan `PRINTING` macet > 60 detik dikembalikan; pekerjaan > 10 menit tidak dicetak; gagal cetak tidak menyentuh antrean pemohon. Admin > Monitor memberi peringatan bila ada yang gagal atau menunggu > 1 menit. `php artisan kiosk:print-jobs` melihat antrean (`--retry=ID` mencetak ulang).
- **Cetak ulang di kiosk (struk tidak keluar karena printer mati atau kertas habis, atau struk hilang):** tidak menerbitkan nomor baru dan tidak mengubah urutan. Dua cara: (1) **pindai ulang QR pendaftaran online** di layar awal, QR yang sudah dipakai tidak lagi ditolak melainkan mencetak ulang tiketnya; (2) **tombol "Struk tidak keluar? Cetak ulang"** di layar awal untuk nomor yang diambil manual: pilih layanan, ketik nomor di papan angka layar, tekan Cetak. Syarat: tiket hari ini berstatus menunggu atau dipanggil (nomor yang sudah dilayani, dilewati, atau dibatalkan ditolak), dan paling banyak `max_reprints` (3) kali per tiket. Struk salinan diberi tanda "CETAK ULANG (salinan, bukan nomor baru)". Layar tidak menampilkan data pribadi, hanya nomor dan layanan. Setiap cetak ulang dicatat sebagai peristiwa `REPRINTED` pada tiket. Berlaku di kedua jalur cetak.
- **Penanda tidak terbukti:** halaman web tidak bisa mendeteksi flag Chrome. `&cetak=chrome` hanya boleh ada pada `.bat` yang memang memakai flag, atau dialog akan muncul.
- **Belum terbukti:** apakah iWare XS-80 menerima ESC/POS. Uji dengan `php artisan kiosk:print-test` (gerbang sebelum jalur ESC/POS dipakai di produksi). Terkirim tidak berarti tercetak benar; kegagalan seperti kertas habis tidak selalu terdeteksi.

### 4.10 Alamat dan Pengamanan Kiosk
- Kiosk tidak punya akun pengguna. Alamatnya memuat **kunci rahasia**: `/kiosk?key=...`, disimpan di `settings.kiosk_key`, dibuat dengan `php artisan kiosk:key` dan ditampilkan di Admin > Pengaturan. Tanpa kunci yang benar semua halaman dan aksi kiosk menjawab 403, sehingga tidak ada nomor yang bisa diterbitkan dari luar. Alamat itu menjadi halaman awal Chrome `--kiosk --kiosk-printing`. Membuat kunci baru mematikan alamat lama.
- Alur: **pemindaian QR pendaftaran online (4.12)** kapan saja di layar awal, atau pilih layanan (ubin dengan status berupa kata, jumlah menunggu) → pilih jenis nomor (Ambil nomor, atau prioritas Lansia/Disabilitas/Ibu hamil bersama petugas) → Nomor Anda (struk tercetak sekali per tiket, kembali otomatis 10 detik). Tanpa sentuhan 60 detik layar kembali ke awal. Daftar layanan memuat ulang tiap 45 detik agar status dan sesi tetap segar.
- Tiket kiosk tidak membawa nama maupun nomor WA (4.8). Halaman tiket kiosk hanya bisa dibuka 10 menit setelah terbit.

### 4.11 Definisi Laporan
- Halaman `/laporan` (admin, kepala MPP, pimpinan): ringkasan **Hari ini** (baca-saja), lalu **Rekap periode** dengan filter tanggal (maksimal 366 hari) dan layanan, tabel per layanan, per hari, dan rincian tiket, serta **Unduh CSV** dengan filter yang sama.
- **Menunggu** = dari `issued_at` sampai `first_called_at` (panggilan pertama). **Dilayani** = dari `serving_started_at` sampai `finished_at`, hanya tiket `DONE`. Rata-rata hanya menghitung tiket yang memiliki cap waktu awal dan akhir yang bersangkutan. **Prioritas** = tiket yang memiliki kategori prioritas, termasuk yang kemudian diturunkan.
- Pembatasan di server: pimpinan hanya layanan penugasannya dan nomor WA tersamar (`6281******890`, juga di CSV); memaksa `service_id` layanan lain menghasilkan 403. Admin dan kepala MPP melihat semua dan nomor penuh.
- CSV: UTF-8 dengan BOM, pemisah titik koma (terbuka langsung di Excel berlokasi Indonesia); sel yang diawali `=`, `+`, `-`, `@` diberi tanda petik di depan agar tidak dijalankan sebagai rumus.

## 5. Metrik Keberhasilan MVP
Ukur 2 minggu pertama setelah soft-launch.

| Metrik | Target | Verifikasi |
|---|---|---|
| Nomor ganda (konkurensi 2 operator + penerbitan paralel) | **0** dari 1.000 operasi simulasi | Script uji + query `GROUP BY` |
| Klik Panggil → muncul di TV + audio mulai | **≤ 3 detik** (p95) | Log `called_at` vs render TV |
| Sentuh kiosk → struk keluar | **≤ 5 detik**, sukses ≥ 98% (100 percobaan) | Uji manual |
| Antrian macet karena WA/API error | **0** | Matikan gateway saat UAT |
| WA terkirim ≤ 60 detik | **≥ 90%** (gateway tidak resmi, mohon jangan ditargetkan lebih tinggi) | `wa_outbox` |
| Pemohon prioritas: median waktu tunggu | **≤ 50% dari median reguler** pada layanan yang sama | Rekap harian |
| Starvation: tiket reguler menunggu karena prioritas | Tidak ada tiket reguler menunggu > 2x median reguler akibat prioritas | Rekap + log panggilan |
| Adopsi pendaftaran online | **≥ 25%** tiket di minggu ke-2 | Rekap `source` |
| No-show | **≤ 15%** | Status `SKIPPED` |
| Layanan tertutup tidak bisa menerbitkan tiket | **100%** (uji semua layanan x jadwal x hari libur) | Uji otomatis |
| Tutup Nomor manual berlaku | **0 tiket baru** terbit setelah penutupan (uji 100 pendaftar paralel saat tombol ditekan) | Uji konkurensi + log |
| Tutup/buka loket tercatat | **100%** aksi punya log (siapa, kapan, alasan); operator **0** kali berhasil mengubah layanan bukan miliknya | Uji otomatis + audit log |
| Status tutup tampil di kiosk/online/TV | **≤ 3 detik** setelah klik (p95) | Stopwatch |
| Pembatasan akses laporan | Pimpinan loket **0** kali berhasil membuka laporan layanan di luar penugasannya (uji URL langsung); peran baca-saja **0** kali berhasil mengubah data | Uji otomatis per peran |
| Kelengkapan nama pemohon pada tiket `DONE` | **100%** | Query laporan harian |
| Panggilan saat jam istirahat | **0** panggilan baru pada 12.00-13.00, sementara tiket tetap **bisa terbit** dan dipanggil setelah istirahat | Uji jadwal otomatis |
| Operator mandiri tanpa bantuan developer | Semua loket aktif pada hari ke-5 | Checklist UAT |

## 6. Arsitektur & Stack

### 6.1 Perbandingan
| Lapisan | Opsi 1 (dipilih) | Opsi 2 | Alasan |
|---|---|---|---|
| Frontend | Blade + Bootstrap 5 + Alpine.js (tanpa build) | SPA Vue/React | Satu repo dan satu deploy; 5 jenis layar tidak perlu API terpisah |
| Backend | **Laravel 8 (PHP 7.3.x)** | CodeIgniter 4.4 (butuh PHP 7.4, tidak cocok dengan server ini) | Anda sangat fasih Laravel; akses server langsung sehingga Composer/`vendor` bukan masalah |
| Pustaka pihak ketiga | `bacon/bacon-qr-code` ^2.0 (QR SVG di server), `jsQR` (baca QR dari kamera kiosk di peramban, `public/js/jsQR.js`, lisensi Apache-2.0), `mike42/escpos-php` ^4.0 (cetak ESC/POS; v5 butuh PHP 8.2) | Pustaka lain untuk QR/cetak | Semuanya kompatibel PHP 7.3; `xmlwriter` (QR) serta `intl` dan `zlib` (ESC/POS) harus aktif, diperiksa `spike:check` |
| Database | **MariaDB 10.1.37 (yang sudah ada)** | PostgreSQL | Tidak ada biaya setup; `FOR UPDATE` cukup |

### 6.2 Kompatibilitas Laravel 8 dengan MariaDB 10.1 (WAJIB dicek Hari 1)
Setahu saya, Laravel 8 secara resmi mensyaratkan MariaDB 10.2+. Pada 10.1 aplikasi biasanya tetap bisa jalan bila:
- Memasang `Schema::defaultStringLength(191)` di `AppServiceProvider` (batas panjang indeks utf8mb4 pada InnoDB 10.1).
- **Tidak memakai** kolom JSON, window function (`ROW_NUMBER`), CTE, atau `SKIP LOCKED`. Gunakan kolom biasa dan query sederhana.
- Semua tabel **InnoDB**. Pastikan juga mesin lain di server tidak memakai MyISAM untuk tabel ini.
- Menjalankan `php artisan migrate` dan seluruh uji konkurensi di server production sebelum menulis fitur (di XAMPP lokal versinya mungkin berbeda).
- Jika uji gagal dan tidak bisa diperbaiki: jalankan instance MariaDB 10.6 terpisah di port lain pada server yang sama (tanpa menyentuh database aplikasi lain), atau CodeIgniter 3.x / PHP native sebagai opsi terakhir (CodeIgniter 4.4 tidak bisa karena butuh PHP 7.4).

### 6.2b Kompatibilitas PHP 7.3.0 di Windows Server 2012 R2 (WAJIB dicek Hari 1)
- **Laravel 8 mendukung PHP ^7.3**, tetapi gunakan seri 8.x terakhir yang tetap kompatibel dan tetapkan di `composer.json`: `"config": {"platform": {"php": "7.3.0"}}` agar Composer tidak menarik paket yang butuh PHP 7.4/8.
- **Hindari sintaks PHP 7.4+:** *typed properties* (`private int $x`), *arrow function* (`fn($x) =>`), operator `??=`, dan *array spread* pada string key. Gunakan `function () use (...)` biasa.
- **Versi PHP dan MariaDB dikunci (keputusan final):** PHP 7.3.0 dan MariaDB 10.1.37 tidak boleh diperbarui karena aplikasi lain di server bergantung padanya. Kombinasi ini sangat mungkin berasal dari satu paket XAMPP 7.3.0. Konsekuensinya: **lingkungan pengembangan Anda harus sama persis** (pasang XAMPP 7.3.0 portable terpisah di laptop), supaya perilaku yang Anda uji sama dengan production. Jika di Hari 1 ditemukan bug khusus PHP 7.3.0 yang menghambat, opsi cadangannya adalah PHP 7.3.x kedua yang dijalankan terpisah khusus untuk vhost aplikasi ini; opsi ini tidak disentuh kecuali terpaksa.
- **Ekstensi:** pastikan aktif `openssl`, `pdo_mysql`, `mbstring`, `curl`, `fileinfo`, `tokenizer`, `ctype`, `json`, `bcmath`/`xml` sesuai kebutuhan Laravel.
- **TLS keluar (ke gateway WA):** di PHP Windows sering muncul error sertifikat. Siapkan `cacert.pem` dan set `curl.cainfo` / `openssl.cafile` di `php.ini`, lalu uji panggilan HTTPS keluar di Hari 1. Windows Server 2012 R2 mendukung TLS 1.2, tetapi pastikan gateway tidak mensyaratkan TLS 1.3.
- **Web server (terkonfirmasi: Apache dari XAMPP):** buat *VirtualHost* khusus untuk domain aplikasi dengan `DocumentRoot` ke folder `public/`, aktifkan `mod_rewrite` dan `AllowOverride All`, dan pasang sertifikat HTTPS di `mod_ssl`. Jangan menaruh aplikasi di `htdocs` bersama aplikasi lain tanpa vhost terpisah. Matikan halaman bawaan XAMPP (`/dashboard`, `phpMyAdmin` tanpa password) dari akses publik. Pastikan jalur `php.exe` (CLI) untuk Task Scheduler sama dengan PHP yang dipakai Apache.
- **Keamanan:** Windows Server 2012 R2, PHP 7.3, dan MariaDB 10.1 semuanya sudah melewati masa dukungan resmi. Karena itu terapkan `display_errors=Off`, firewall hanya membuka 80/443 ke publik, port DB hanya lokal, dan akun operator berpassword kuat.
- **Browser klien (terkonfirmasi):** kiosk memakai Windows 11, dan semua perangkat lain dipastikan Windows 10 ke atas. **Google Chrome (versi stabil terbaru) menjadi browser standar** untuk kiosk, PC TV, dan 12 laptop. Edge juga mendukung flag yang sama sebagai cadangan, tetapi satu browser untuk semua perangkat lebih mudah dirawat. Aktifkan pembaruan otomatis Chrome.

### 6.3 Biaya Bulanan (estimasi)
| Komponen | Biaya |
|---|---|
| Server aplikasi + DB | Rp 0 (on-premise) |
| Domain/SSL | Rp 0 jika subdomain instansi; jika beli sendiri ± Rp 15.000 |
| Gateway WA tidak resmi | ± Rp 25.000-100.000 |
| Kertas thermal 80mm | ± Rp 100.000-300.000 |
| **Total** | **± Rp 125.000-415.000** |

### 6.4 Target Teknis
| Aspek | Target | Alat |
|---|---|---|
| `POST /call-next` | p95 ≤ 200 ms, p99 ≤ 500 ms (LAN) | k6/ab, 2 operator paralel |
| `GET /api/display/state` | p95 ≤ 100 ms, payload ≤ 5 KB | k6, 10 klien polling 2 dtk |
| `POST /ticket` | p95 ≤ 300 ms | k6, 50 pendaftar paralel |
| Load HP pemohon (4G) | LCP ≤ 2,5 dtk, transfer ≤ 500 KB | Lighthouse mobile |
| Load operator/TV/kiosk (LAN) | ≤ 1 dtk | DevTools |
| Uptime jam layanan | ≥ 99,5% (≈ ≤ 53 menit/bulan) | Ping tiap menit |
| Ketahanan | Panggilan tetap 100% saat gateway WA mati | Uji UAT |
| Pemulihan | Restart server → normal ≤ 10 menit | Runbook + simulasi |

### 6.5 Catatan Hardware
- **Kiosk (PC AIO + iWare XS-80):** pasang driver, jadikan printer default, ukuran kertas 80mm. Chrome (jalur Chrome, lihat 4.13) dijalankan dengan `--kiosk --kiosk-printing` **lewat berkas `deploy/chrome-kiosk.bat`** (Chrome dari ikon biasa tetap menampilkan dialog cetak; printer struk harus printer bawaan Windows, bukan "Microsoft Print to PDF"). CSS struk: `@page { size: 80mm auto; margin: 0 }`, lebar konten ± 72mm. XS-80 memotong kertas otomatis (terkonfirmasi): atur opsi *cut* di driver (potong di akhir dokumen) dan beri ruang kosong ±10 mm di bawah isi struk agar potongan tidak memotong teks. Uji 100 cetak berturut-turut.
- **TV Display (PC AIO + TV via HDMI):** audio keluar lewat TV. Jalankan Chrome dengan `--autoplay-policy=no-user-gesture-required` agar audio berbunyi tanpa klik. Matikan sleep/screensaver Windows.
- **Laptop loket:** buka dashboard operator di Chrome (bookmark atau Add to Home Screen).
- **Worker WA di server (Windows Server 2012 R2):** buat tugas Task Scheduler yang menjalankan `php artisan wa:work` tiap menit. Perintah itu berputar sendiri selama ±55 detik (kirim, `sleep` 5 detik, ulang), sehingga efektifnya antrian WA diproses tiap 5 detik. Jalankan dengan akun khusus, aktifkan "jangan mulai instance baru jika masih berjalan", dan pantau lewat halaman log WA admin. Tambah satu tugas `schedule:run` tiap menit untuk pekerjaan terjadwal lain (reset harian, penutupan otomatis).

## 7. Roadmap 20 Hari Kerja (diperbarui)
Penambahan prioritas, jadwal per layanan, dan layanan dinamis memakan ± 2-3 hari. Untuk menutupinya, ada *spike* risiko di awal dan buffer di akhir.

| Hari | Fokus | Keluaran |
|---|---|---|
| 1 | **Spike:** cek PHP 7.3/ekstensi/Task Scheduler/TLS keluar di server, `composer install` dengan platform php 7.3.0, `migrate` di MariaDB 10.1, HTTPS domain, cetak percobaan XS-80 dari Chrome kiosk, script uji lock | Keputusan go/no-go stack; printer terbukti jalan |
| 2 | Skema DB + migration (tickets, services, counters, schedules, closures, state, wa_outbox) | DB siap, tanpa JSON/CTE |
| 3-4 | Auth Admin/Operator, CRUD layanan + loket + jadwal + hari libur | Admin bisa tambah layanan |
| 5-6 | Inti antrian: terbit tiket, panggil dengan lock, aturan prioritas + starvation guard | Uji 1.000 operasi paralel = 0 duplikat |
| 7-8 | Web pemohon + tiket digital live + kiosk dinamis + struk 80mm | Walk-in dan online masuk pool yang sama |
| 9-11 | Dashboard operator (Panggil, Recall, Layani, Lewati, Terlewat, turunkan prioritas, **Tutup/Buka Nomor & Tutup Loket** + log) + QR poster | Operator nyaman di laptop |
| 12-14 | TV display dinamis + audio MP3 (rekaman huruf/angka/loket dibuat dulu) + **CRUD & playlist media pengumuman** | TV bunyi berurutan tanpa tabrakan; media admin tampil |
| 15-16 | Gateway WA + outbox + worker + 3 template | Panggil tetap cepat saat gateway mati |
| 17-18 | Monitor live admin/pimpinan/kepala MPP (baca-saja), log WA + Resend, laporan per peran + rekap CSV | Admin bisa memantau dan mengunduh rekap |
| 19 | Deploy production, setup Chrome kiosk (kiosk, TV, laptop), UAT dengan staf | Soft-launch siap |
| 20 | **Buffer** perbaikan bug | - |

Jika jadwal mulai mundur, yang dipangkas lebih dulu: pesan WA "sisa 2", lalu ekspor CSV, bukan inti antrian.

### 7b. Status Implementasi (diperbarui)
Sudah dibangun dan diuji otomatis (134 tes): autentikasi dan peran; inti antrean (terbit tiket dengan kunci baris, panggil dengan penjaga prioritas, perpindahan status, sesi loket, Tutup/Buka Nomor dan Loket); dashboard operator; kiosk dan struk 80 mm; layar TV (polling, antrean suara, playlist pengumuman, teks berjalan); web pemohon dan tiket digital live; admin (monitor live, layanan + jadwal + loket, hari libur, pengumuman TV, pengguna, pengaturan, log WhatsApp); pengirim WA; laporan dan CSV. Bukti konkurensi: `php artisan queue:concurrency-check` (8 proses, 320 tiket: 0 nomor ganda/hilang, 0 panggilan ganda) di PHP 7.4 + MariaDB 10.4 lokal.
**Pendaftaran QR (v1.6):** dibangun dan diuji otomatis (QR dibaca ulang dengan pembaca independen); pembacaan lewat kamera AIO **belum diuji pada perangkat sebenarnya** (kecerahan layar HP, silau, jarak baca).
**Cetak struk dua jalur dan cetak ulang (v1.7):** dibangun dan diuji otomatis (11 tes cetak, termasuk byte ESC/POS lewat konektor pengintai dan cetak ulang di kedua jalur). **Belum teruji pada printer fisik:** apakah iWare XS-80 menerima ESC/POS belum diketahui; `php artisan kiosk:print-test` di PC kiosk adalah gerbangnya (IP printer belum ditetapkan). Uji lokal lewat nama printer Windows `POS80` gagal karena printer belum dibagikan.
**Belum dibangun / belum terbukti:** rekaman MP3 suara panggilan (sementara memakai suara Windows id-ID), pembatalan tiket oleh pemohon (status `CANCELLED` sudah ada), spike server Hari 1 (PHP 7.3.0 + MariaDB 10.1.37, TLS keluar, XS-80, autoplay TV, Task Scheduler), pengujian di perangkat asli (kiosk sentuh, TV, laptop loket), dan gateway WA sungguhan (penyedia belum dipilih), serta pembaca QR lewat kamera AIO dan cetak ESC/POS di perangkat asli.

## 8. Keputusan Final
1. Prioritas hanya diterbitkan di kiosk bersama petugas: **ya**.
2. Penerbitan tiket berhenti **setelah petugas loket menekan Tutup Nomor** (tanpa cutoff menit otomatis); jam tutup jadwal tetap menjadi batas pengaman.
3. Setelah **3** panggilan prioritas berturut-turut, 1 reguler dipanggil.
4. Server: **Windows Server 2012 R2, PHP 7.3.0**. Tetap Laravel 8 dengan batasan sintaks PHP 7.3 (6.2b).
5. Layanan 2 loket = 2 laptop terpisah di loket yang sama: **ya**.
6. Rekaman audio huruf/angka/loket: hasil TTS Bahasa Indonesia, disimpan sebagai MP3 lokal, dibuat sekali (Hari 12).
7. Operator boleh membuka kembali layanan yang ditutup sesama operator layanan itu; layanan yang ditutup admin hanya bisa dibuka admin.

8. Web server: Apache (XAMPP). PHP 7.3.0 dan MariaDB 10.1.37 **tidak diperbarui**.
9. Klien: kiosk Windows 11, semua perangkat lain Windows 10 ke atas. Browser standar: Google Chrome.
10. Printer XS-80: memotong kertas otomatis.
11. Alamat kiosk dilindungi kunci rahasia di URL (`kiosk:key`), bukan akun (4.10).
12. Pesan WA yang sudah basi tidak dikirim (kedaluwarsa per jenis pesan), dan gateway WA bawaan nonaktif sampai admin mengaktifkannya (4.5).
13. Pendaftaran online dibatasi per alamat IP per jam (`online_rate_limit_per_hour`, bawaan 10); hanya pendaftaran yang berhasil dihitung.
17. **Cetak struk kiosk dua jalur** (4.13): Chrome `--kiosk-printing` atau ESC/POS lewat antrean `print_jobs`, dipilih lewat penanda `cetak=chrome`; bawaan tanpa penanda = ESC/POS.
16. **Pendaftaran online menghasilkan QR dan nomor terbit saat dipindai di kiosk** (4.12). Koreksi atas implementasi awal yang salah (nomor langsung terbit saat mendaftar).
14. Laporan: definisi waktu menunggu/dilayani dan CSV titik koma seperti 4.11; tanpa grafik di MVP.
15. Layanan, loket, dan pengguna tidak dihapus, hanya dinonaktifkan (tiket dan log merujuk padanya); kode layanan tidak bisa diubah setelah dibuat.

### Hal yang masih perlu dibuktikan di Hari 1 (uji, bukan keputusan)
- `composer install` + `migrate` berhasil di PHP 7.3.0 dan MariaDB 10.1.37 server production (dan di XAMPP 7.3.0 lokal Anda).
- HTTPS keluar ke gateway WA berhasil (`cacert.pem`).
- Cetak struk 80mm dari Chrome `--kiosk-printing` di kiosk Windows 11, termasuk pemotongan otomatis.
- Kamera kiosk membaca QR: kamera menyala tanpa pertanyaan izin, QR dari HP (layar terang dan redup) terbaca dan nomor tercetak ≤ 5 detik.
- Audio TV berbunyi otomatis dengan flag autoplay; periksa juga apakah PC TV punya suara Windows bahasa Indonesia (cadangan bila MP3 belum ada).
- `php artisan queue:concurrency-check` lulus pada database `_scratch` di MariaDB 10.1.37 (migrasi dan penguncian baris).
- media pengumuman tersaji lewat rute `/media/pengumuman/{id}` (tanpa symlink), dan `upload_max_filesize`/`post_max_size` cukup untuk video.
- `php artisan wa:test` ke nomor sendiri, lalu tugas Task Scheduler `wa:work` tiap menit ("jangan mulai instance baru").

## 9. Rekomendasi Final
**Laravel 8 (PHP 7.3.x, Windows Server 2012 R2) + Blade + Bootstrap 5 + Alpine.js + MariaDB 10.1.37 yang ada, di server on-premise Pemda dengan domain + HTTPS.**
1. Satu aplikasi dan satu deploy memberi peluang terbaik selesai dalam 20 hari.
2. Anda fasih Laravel, dan fitur yang dibutuhkan (auth, throttling, scheduler, migration) sudah tersedia.
3. `FOR UPDATE` pada baris state per layanan menyelesaikan locking tanpa `SKIP LOCKED`.
4. Biaya operasional hanya WA + kertas.
5. Risiko terbesar (kompatibilitas PHP 7.3 + MariaDB 10.1, cetak XS-80, WA tidak resmi) diuji atau dimitigasi sejak Hari 1, dan WA tidak berada di jalur kritis.
