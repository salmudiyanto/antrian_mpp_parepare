# Daftar Periksa Spike Hari 1: Server Produksi

Tujuan: memutuskan **go / no-go** untuk stack (Laravel 8, PHP 7.3.0, MariaDB 10.1.37, Apache XAMPP, Windows Server 2012 R2) dan membuktikan perangkat keras. Semua langkah di bawah belum pernah dijalankan di server asli; di mesin pengembangan lokal (PHP 7.4.29, MariaDB 10.4.24) semuanya sudah lulus.

Isi kolom **Hasil** (OK / GAGAL + catatan) saat mengerjakan. Berhenti dan putuskan bila ada item bertanda **[KRITIS]** yang GAGAL (lihat bagian 9).

Perintah ditulis untuk `cmd` Windows di folder aplikasi. Contoh jalur: `D:\aplikasi\antrian_mpp`.

---

## 0. Persiapan (di mesin pengembangan, sebelum ke server)
Fakta yang sudah saya periksa dari kode:
- `composer.lock` dihasilkan dengan `platform: php 7.3.0`; **tidak ada paket yang mensyaratkan PHP di atas 7.3**.
- Tidak ada sintaks PHP 7.4+ di `app/`, `routes/`, `database/`, `config/` (tanpa `fn`, properti bertipe, `??=`, `?->`, `match`, `str_contains`).
- Belum pernah dijalankan di PHP 7.3.0 sungguhan: itu tugas spike ini.

| # | Langkah | Hasil |
|---|---|---|
| 0.1 | Salinan aplikasi siap: `vendor/` dibangun lokal dengan `composer install --no-dev --optimize-autoloader` (platform 7.3.0 sudah di `composer.json`), lalu seluruh folder (termasuk `vendor/`) disalin ke server. Dianjurkan bila server tidak punya internet atau Composer | |
| 0.2 | Siapkan berkas pendukung: sertifikat HTTPS, domain mengarah ke server, `cacert.pem` terbaru (https://curl.se/ca/cacert.pem) | |
| 0.3 | Siapkan: jalur `php.exe` yang dipakai Apache (`php -v` dan `phpinfo()` harus versi sama dengan CLI) | |

## 1. PHP 7.3.0 di server [KRITIS]
| # | Langkah / perintah | Lulus bila | Hasil |
|---|---|---|---|
| 1.1 | `php -v` | `PHP 7.3.0` | |
| 1.2 | `php -m` | ada `openssl curl mbstring pdo_mysql fileinfo json ctype tokenizer xml xmlwriter bcmath intl zlib` (`xmlwriter` dipakai pembuat QR; `intl` dan `zlib` dipakai escpos-php) | |
| 1.3 | php.ini: `date.timezone=Asia/Makassar`, `upload_max_filesize=50M`, `post_max_size=52M`, `max_execution_time=60`, `memory_limit=256M`, `extension=openssl`, `extension=curl`, `extension=fileinfo`, `extension=mbstring`, `extension=pdo_mysql` | `php -i` menampilkan nilai itu | |
| 1.4 | php.ini TLS: `curl.cainfo="D:\...\cacert.pem"` dan `openssl.cafile="D:\...\cacert.pem"` | `php artisan spike:check` bagian TLS menunjukkan jalur | |
| 1.5 | Apache memakai php.ini yang sama: buka satu halaman berisi `phpinfo()` sementara, cocokkan "Loaded Configuration File", lalu **hapus halaman itu** | Versi dan ini sama dengan CLI | |

## 2. Aplikasi dan database [KRITIS]
| # | Langkah / perintah | Lulus bila | Hasil |
|---|---|---|---|
| 2.1 | Salin `.env.example` menjadi `.env`; isi `APP_URL=https://<domain>`, `APP_ENV=production`, `APP_DEBUG=false`, `DB_*`; `php artisan key:generate` | tanpa galat | |
| 2.2 | Buat database `antrian_mpp` (utf8mb4) dan akun MySQL khusus aplikasi (bukan `root`) | koneksi berhasil | |
| 2.3 | `php artisan migrate --force` | **18 migrasi selesai tanpa galat** di MariaDB 10.1.37 (tanpa JSON/CTE; indeks varchar memakai 191) | |
| 2.4 | `php artisan db:seed --class=SettingsSeeder` lalu `php artisan db:seed --class=AdminSeeder` (set `SEED_ADMIN_USERNAME` dan `SEED_ADMIN_PASSWORD` di `.env` lebih dulu) | akun admin ada | |
| 2.5 | `php artisan kiosk:key` | alamat kiosk tercetak; catat | |
| 2.6 | (opsional) `php artisan storage:link` — tidak dipakai lagi, media disajikan lewat rute | - | |
| 2.7 | `php artisan config:cache` dan `php artisan route:cache` | tanpa galat (routes memakai controller, bukan closure) | |
| 2.8 | `php artisan spike:check` | **GAGAL: 0**; tinjau semua PERINGATAN | |

## 3. Bukti penguncian di MariaDB 10.1.37 [KRITIS]
Uji ini menghapus semua data pada database yang dipakai. **Pakai database terpisah berakhiran `_scratch`**, jangan database produksi.

Catatan: konfigurasi yang sudah di-cache (`config:cache`) mengabaikan variabel lingkungan, jadi jalankan `php artisan config:clear` sebelum bagian ini dan `php artisan config:cache` lagi sesudahnya. Perintah ini menolak berjalan bila nama database bukan `_test`/`_scratch`.

| # | Langkah / perintah | Lulus bila | Hasil |
|---|---|---|---|
| 3.1 | Buat database `antrian_mpp_scratch` | ada | |
| 3.2 | `set DB_DATABASE=antrian_mpp_scratch&& php artisan queue:concurrency-check --workers=8 --per=40` | `LULUS`: 320/320 tiket, nomor unik, `terbesar = last_seq`, 0 panggilan ganda, 0 tiket tak terpanggil | |
| 3.3 | Ulangi dengan beban lebih besar: `--workers=12 --per=100` (12 loket, 1.200 tiket) | `LULUS` | |
| 3.4 | Jalankan 3.2 sekali lagi saat Apache sedang melayani halaman (buka kiosk dan TV) | `LULUS` | |

Bila 3.2 GAGAL: catat keluarannya; **jangan lanjut ke produksi** (lihat bagian 9).

## 4. Apache, HTTPS, dan halaman [KRITIS]
| # | Langkah | Lulus bila | Hasil |
|---|---|---|---|
| 4.1 | Pasang VirtualHost dari `deploy/apache-vhost.conf.example` (DocumentRoot ke `public/`, `AllowOverride All`, `mod_rewrite`, `mod_ssl`, `mod_headers` aktif); restart Apache | `https://<domain>/` menampilkan halaman pemohon | |
| 4.2 | `http://<domain>/` | dialihkan ke HTTPS | |
| 4.3 | `https://<domain>/.env` dan `https://<domain>/storage/logs/laravel.log` | **404/403** (tidak bisa diunduh) | |
| 4.4 | `https://<domain>/masuk`, login admin, buka Admin > Monitor, Layanan, Pengumuman | semua halaman terbuka | |
| 4.5 | Matikan halaman bawaan XAMPP: `/dashboard`, phpMyAdmin tanpa kata sandi tidak bisa diakses dari luar server | tertutup | |
| 4.6 | Dari HP (jaringan seluler): buka halaman pemohon | terbuka, sertifikat dipercaya | |

## 5. Data uji dan alur dasar
| # | Langkah | Lulus bila | Hasil |
|---|---|---|---|
| 5.1 | Admin: buat 2 layanan + 2 loket masing-masing + jadwal hari ini (jam buka sudah lewat) | tersimpan | |
| 5.2 | Admin > Pengguna: buat 2 petugas, tugaskan ke layanan | tersimpan | |
| 5.3 | Pemohon (HP): daftar online | halaman **QR** muncul dan **belum ada nomor antrean** | |
| 5.3b | Pindai QR itu di kiosk | nomor terbit, halaman HP otomatis berubah menjadi tiket digital, "Di depan Anda" tampil | |
| 5.4 | Petugas (laptop loket): pilih loket, Panggil berikutnya, Mulai layani, isi nama, Selesai | status berubah di tiket HP dalam ≤ 5 detik | |
| 5.5 | Dua laptop memanggil dari layanan yang sama bersamaan | tidak ada nomor yang sama | |
| 5.6 | Laporan: `/laporan` dan Unduh CSV | angka sesuai; CSV terbuka di Excel dengan kolom benar | |

## 6. Kiosk dan printer XS-80 [KRITIS untuk kiosk]
| # | Langkah | Lulus bila | Hasil |
|---|---|---|---|
| 6.1 | Pasang driver XS-80, jadikan printer bawaan, kertas 80 mm, opsi potong di akhir dokumen | cetak uji Windows berhasil | |
| 6.2 | Salin `deploy/chrome-kiosk.bat.example` menjadi `chrome-kiosk.bat`, isi alamat dari `kiosk:key`; jalankan | layar penuh, tanpa bilah alamat | |
| 6.3 | Sentuh layanan, Ambil nomor | struk tercetak **otomatis tanpa dialog cetak** | |
| 6.4 | Periksa struk: isi tidak terpotong, ruang kosong bawah cukup, pemotong tidak memotong teks | OK | |
| 6.5 | Ukur waktu dari sentuhan sampai struk keluar (10 kali) | ≤ 5 detik | |
| 6.6 | **100 cetak berturut-turut** (boleh dengan nomor uji) | sukses ≥ 98 dari 100, tanpa kertas macet | |
| 6.6b | **Kamera QR:** buka kiosk lewat `chrome-kiosk.bat` (cek ORIGIN, HTTPS atau flag). Kamera AIO harus menyala tanpa pertanyaan izin dan pratinjau tampil. Daftar online dari HP, arahkan QR ke kamera. Ulangi dengan layar HP redup dan terang, jarak 15 sampai 40 cm | nomor tercetak ≤ 5 detik; nama dan WA pemohon masuk ke tiket (cek di dashboard operator dan Log WhatsApp) | |
| 6.6c | Pindai QR yang sama dua kali; pindai QR kedaluwarsa; pindai QR asal-asalan | pesan jelas di layar kiosk, tidak ada nomor ganda | |
| 6.6d | **Cetak jalur Chrome:** buka kiosk dengan `chrome-kiosk.bat` (alamat memuat `&cetak=chrome`). Ambil 3 nomor berturut-turut | struk tercetak tanpa dialog, terpotong benar, layar kiosk tidak tertutup | |
| 6.6e | **Gerbang ESC/POS:** di PC kiosk isi `.env` (`KIOSK_PRINTER_HOST` = IP tetap printer), jalankan `php artisan kiosk:print-test` | struk uji: judul tebal, nomor besar, rata tengah, garis putus, potongan tidak memotong teks. Bila salah, jalur ESC/POS tidak dipakai | |
| 6.6f | Jalankan `kiosk-print-work.bat`, buka kiosk **tanpa** penanda, ambil 3 nomor | 3 struk tercetak tanpa dialog, `php artisan kiosk:print-jobs` menunjukkan DONE. Matikan printer, ambil nomor: pekerjaan mencoba ulang lalu FAILED, Monitor admin memberi peringatan, antrean tetap jalan | |
| 6.6g | **Cetak ulang:** ambil nomor, matikan printer (atau lepas kertas), ambil nomor lagi. Nyalakan lagi, tekan "Struk tidak keluar? Cetak ulang", pilih layanan, ketik nomor. Ulangi dengan QR pendaftaran online: pindai QR yang sama dua kali | struk salinan tercetak bertanda CETAK ULANG, nomor tidak berubah, tidak ada nomor baru; percobaan ke-4 ditolak dengan pesan hubungi petugas | |
| 6.7 | Prioritas (Lansia) tercetak dengan "PRIORITAS: LANSIA" | OK | |
| 6.8 | Biarkan layar kiosk menganggur 3 jam | tetap menjawab, tidak 419 (sesi kedaluwarsa) | |
| 6.9 | Cabut jaringan sebentar lalu sambung | kiosk pulih tanpa muat ulang manual | |

## 7. Layar TV dan suara
| # | Langkah | Lulus bila | Hasil |
|---|---|---|---|
| 7.1 | `deploy/chrome-tv.bat.example` menjadi `chrome-tv.bat`; jalankan di PC TV (HDMI) | layar penuh | |
| 7.2 | Matikan sleep, screensaver, dan mati layar Windows | TV tidak padam sendiri | |
| 7.3 | Panggil nomor dari laptop loket | nomor muncul di TV ≤ 3 detik dan **suara berbunyi tanpa klik** | |
| 7.4 | Panggil 3 nomor beruntun cepat | diucapkan berurutan, tanpa tumpang tindih | |
| 7.5 | Panggil ulang tiket | berbunyi lagi sekali | |
| 7.6 | Muat ulang TV (F5) saat ada panggilan lama | panggilan lama **tidak** berbunyi lagi | |
| 7.7 | Suara: periksa apakah ada suara Windows bahasa Indonesia (`id-ID`) di PC TV, atau rekaman MP3 sudah di `public/audio/` (daftar di `public/audio/README.txt`) | salah satu tersedia dan terdengar jelas | |
| 7.8 | Admin: unggah 1 gambar dan 1 video (≤ 50 MB) | keduanya tayang bergantian; video tanpa suara | |
| 7.9 | Putuskan jaringan PC TV 30 detik lalu sambung | tampilan terakhir bertahan, lalu pulih sendiri | |

## 8. WhatsApp dan Task Scheduler
| # | Langkah | Lulus bila | Hasil |
|---|---|---|---|
| 8.1 | Pilih penyedia gateway; isi `WA_GATEWAY_URL`, `WA_GATEWAY_TOKEN`, dan nama header/isian di `.env` sesuai dokumentasi penyedia; `php artisan config:cache` | tersimpan | |
| 8.2 | `php artisan spike:check --url=https://<host gateway>` | TLS keluar OK (tidak ada galat sertifikat) | |
| 8.3 | `php artisan wa:test 08xxxxxxxxxx` (nomor sendiri) | `Terkirim` dan pesan diterima | |
| 8.4 | Admin > Pengaturan > Gateway WhatsApp = Aktif | tersimpan | |
| 8.5 | Salin `deploy/wa-work.bat.example` menjadi `wa-work.bat`; buat tugas Task Scheduler: pemicu tiap 1 menit tanpa batas, akun khusus, **"Jangan mulai instance baru jika masih berjalan"**, jalankan baik saat pengguna masuk maupun tidak | tugas berjalan; `storage\logs\wa-work.log` bertambah | |
| 8.6 | Daftar online dengan nomor WA sendiri lalu pindai QR di kiosk | pesan "tiket terbit" tiba ≤ 60 detik setelah **pemindaian** (bukan setelah mendaftar) | |
| 8.7 | Panggil tiket itu | pesan "dipanggil" tiba ≤ 60 detik | |
| 8.8 | Ulangi 10 kali dan catat berapa yang tiba ≤ 60 detik | ≥ 9 dari 10 | |
| 8.9 | **Matikan gateway** (kosongkan token): ambil nomor, panggil, selesaikan | **antrean tetap normal**; pesan berstatus Gagal/Menunggu di Admin > Log WhatsApp | |
| 8.10 | Nyalakan lagi, tekan Kirim ulang pada pesan gagal yang masih relevan | terkirim | |

## 9. Keputusan go / no-go
| Kondisi | Keputusan |
|---|---|
| Semua item [KRITIS] (bagian 1, 2, 3, 4) OK | **GO**, lanjut deploy dan UAT |
| 2.3 gagal karena migrasi/MariaDB 10.1 | Catat pesan galat; kemungkinan perbaikan kecil di migrasi (panjang indeks, `utf8mb4`). Perbaiki, ulangi bagian 2 |
| 3.2 gagal (nomor ganda atau panggilan ganda) | **NO-GO** untuk MariaDB 10.1.37 apa adanya; periksa `transaction_isolation`/mesin tabel sebelum apa pun. Alternatif: tingkatkan MariaDB |
| 1.x gagal karena PHP 7.3.0 tidak memuat paket tertentu | Catat paket dan pesan; kemungkinan perlu menurunkan versi satu paket (`composer update vendor/paket` dengan platform 7.3.0) |
| 6.x kiosk gagal cetak otomatis | Periksa `--kiosk-printing`, printer bawaan, ukuran kertas. Cadangan: sementara layani kiosk dengan petugas membacakan nomor |
| 7.3 suara tidak berbunyi | Periksa flag autoplay dan output audio HDMI; cadangan: klik sekali di layar TV |
| 8.x WA gagal | **Bukan penghambat**: WA tambahan. Luncurkan dengan gateway nonaktif; lanjutkan setelah penyedia siap |

## 10. Setelah spike lulus
- Catat versi sebenarnya (PHP, MariaDB, Apache, Chrome, Windows) dan simpan hasil tabel ini.
- Hapus database `antrian_mpp_scratch`.
- Rekam MP3 suara (44 berkas, daftar di `public/audio/README.txt`) bila suara Windows id-ID tidak ada atau kurang jelas.
- Ganti kata sandi akun admin awal; matikan akun contoh.
- Cadangan harian database (`mysqldump` lewat Task Scheduler) dan salinan folder `storage/app/public`.
- Perbarui PRD 7b dan bagian "Hal yang masih perlu dibuktikan" dengan hasil nyata.
