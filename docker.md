# Uji lokal dengan Docker

Tujuan: menjalankan aplikasi di PHP 7.3 + Apache + MariaDB 10.1.37 (mendekati produksi) sebelum dipakai di server.
Semua perintah dijalankan dari folder project (`c:\xampp\htdocs\antrian_mpp`) di PowerShell atau Git Bash.

> **Belum teruji:** berkas Docker ini ditulis tanpa Docker terpasang di mesin penulisnya, jadi belum pernah dibangun.
> Bila ada langkah yang gagal, lihat bagian "Masalah umum" di bawah, lalu kabari agar diperbaiki.

## Isi setup

| Berkas | Fungsi |
|---|---|
| `docker-compose.yml` | Layanan `app` (Apache + PHP 7.3), `db` (MariaDB 10.1.37), `phpmyadmin`, `wa-worker` (opsional) |
| `docker/Dockerfile` | PHP 7.3 dengan ekstensi `pdo_mysql bcmath intl zip` (xmlwriter dan zlib sudah bawaan), Composer 2 |
| `docker/apache.conf`, `docker/php.ini` | DocumentRoot `public`, zona waktu Asia/Makassar, batas unggah 50 MB |
| `docker/initdb/01-databases.sql` | Membuat database `antrian_mpp` dan `antrian_mpp_test` saat pertama kali |
| `.env.docker.example` | Contoh konfigurasi untuk container (salin menjadi `.env.docker`) |

Alamat setelah jalan: aplikasi `http://localhost:8080`, phpMyAdmin `http://localhost:8081`, database dari luar container `127.0.0.1:3307` (user `root`, sandi `root`).

## 1. Prasyarat

Docker Desktop (mode WSL2) sudah berjalan. Periksa:

```
docker --version
docker compose version
```

Port `8080`, `8081`, dan `3307` harus bebas (XAMPP memakai 80 dan 3306, jadi aman).

## 2. Pertama kali

```
# 1. Berkas konfigurasi container
copy .env.docker.example .env.docker          # PowerShell/cmd. Git Bash: cp .env.docker.example .env.docker

# 2. Bangun image
docker compose build

# 3. Nyalakan database dan tunggu sehat (sekitar 20-60 detik pertama kali)
docker compose up -d db
docker compose ps

# 4. Pasang dependensi PHP ke volume vendor (termasuk phpunit)
docker compose run --rm app composer install

# 5. Buat APP_KEY, lalu tempel hasilnya ke baris APP_KEY= di .env.docker
docker compose run --rm app php artisan key:generate --show

# 6. Nyalakan aplikasi
docker compose up -d

# 7. Hak tulis folder (perlu karena kode dipasang dari Windows) dan tautan media pengumuman
docker compose exec app chmod -R 777 storage bootstrap/cache
docker compose exec app php artisan storage:link  # opsional, media sudah disajikan lewat rute

# 8. Tabel, pengaturan, akun admin, dan data contoh (APP_ENV=local menambahkan layanan A-L contoh)
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --force
```

Catat baris `Akun admin dibuat. Username: ... | Kata sandi: ...` dari langkah 8 (hanya tampil sekali).
Untuk memilih sendiri, isi `SEED_ADMIN_USERNAME` dan `SEED_ADMIN_PASSWORD` di `.env.docker` sebelum `db:seed`.
Akun contoh lain dari seeder lokal: `operator_a1`, `operator_a2`, `pimpinan_a`, `kepala_mpp` (kata sandi `password`).

```
# 9. Alamat kiosk (berisi kunci rahasia)
docker compose exec app php artisan kiosk:key --show
```

Ganti `http://localhost/` pada hasilnya menjadi `http://localhost:8080/`. Contoh: `http://localhost:8080/kiosk?key=...`.

## 3. Impor database (phpMyAdmin)

phpMyAdmin ikut menyala bersama `docker compose up -d` di `http://localhost:8081` (sudah masuk otomatis sebagai `root`).

1. Pilih database **`antrian_mpp`** di kolom kiri (sudah dibuat otomatis).
2. Tab **Import** > pilih berkas `.sql` (batas unggah 256 MB) > **Import**. Untuk `.sql.gz` atau `.zip` pilihan kompresi dikenali otomatis.
3. Jangan mengimpor ke `antrian_mpp_test`: database itu dikosongkan setiap kali tes berjalan.

Lewat baris perintah (lebih cepat untuk berkas besar):

```
docker compose exec -T db mysql -uroot -proot antrian_mpp < dump.sql
```

**Awas versi MariaDB.** Database lokal XAMPP Anda MariaDB 10.4, sedangkan container (dan produksi) 10.1. Ekspor dari 10.4 sering memuat `DEFAULT current_timestamp()` dan sintaks lain yang baru ada di 10.2 ke atas; impor ke 10.1 akan berhenti dengan galat 1064. Cara aman:

- Jalankan `docker compose exec app php artisan migrate --force` lebih dulu (struktur dibuat oleh migrasi, sudah teruji di 10.1), lalu ekspor dari phpMyAdmin XAMPP dengan opsi **Custom > Format-specific/Object creation: hanya Data** (struktur tidak diekspor), dan kosongkan tabel `settings` yang sudah terisi seeder bila bentrok (`TRUNCATE settings;` atau pilih "Replace" pada opsi data).
- Berkas dari server produksi MariaDB 10.1 (versi sama) bisa diimpor utuh.

Setelah impor, ganti `kiosk_key` bila perlu: `docker compose exec app php artisan kiosk:key --show`.

## 4. Alamat yang dicoba

| Layar | Alamat |
|---|---|
| Web pemohon | `http://localhost:8080/` |
| Masuk petugas | `http://localhost:8080/login` |
| TV | `http://localhost:8080/tv` |
| Kiosk | `http://localhost:8080/kiosk?key=KUNCI` |
| Kiosk, jalur Chrome (cetak dengan dialog/flag) | tambahkan `&cetak=chrome` |

Kamera kiosk hanya bekerja di `localhost` atau HTTPS. Dari PC lain lewat `http://IP-PC:8080` kamera diblokir kecuali Chrome dijalankan dengan
`--unsafely-treat-insecure-origin-as-secure=http://IP-PC:8080` (lihat `deploy/chrome-kiosk.bat.example`).

## 5. Pemeriksaan sebelum produksi

```
# Ekstensi, versi PHP/MariaDB, folder, dan TLS keluar. Seluruhnya harus OK (peringatan APP_DEBUG wajar di lokal)
docker compose exec app php artisan spike:check

# Seluruh tes otomatis. WAJIB -e DB_DATABASE=antrian_mpp_test agar database `antrian_mpp` tidak terhapus
# (tes juga menolak berjalan di database yang namanya tidak berakhiran _test)
docker compose exec -e DB_DATABASE=antrian_mpp_test app php artisan test

# Bukti konkurensi di PHP 7.3 + MariaDB 10.1: 8 proses, 320 tiket, harus 0 nomor ganda/hilang
docker compose exec -e DB_DATABASE=antrian_mpp_test app php artisan migrate:fresh --force
docker compose exec -e DB_DATABASE=antrian_mpp_test app php artisan queue:concurrency-check
```

Dua pemeriksaan terakhir adalah yang paling berguna: tes ini memakai versi PHP dan MariaDB yang sama dengan produksi.
Perintah `migrate:fresh` di atas hanya menyentuh `antrian_mpp_test`.

## 6. Pengirim WhatsApp (opsional)

Bawaannya gateway nonaktif (`null`), pesan hanya menumpuk di `wa_outbox`. Untuk menjalankan pekerjanya:

```
docker compose --profile worker up -d wa-worker
docker compose logs -f wa-worker
```

Isi `WA_GATEWAY_*` di `.env.docker` dan pilih gateway di Admin > Pengaturan bila ingin mengirim sungguhan.
Setelah mengubah `.env.docker`: `docker compose up -d --force-recreate app`.

## 7. Printer struk

Container tidak bisa memakai printer USB Windows. Jalur Chrome (`--kiosk-printing`) berjalan di Chrome pada PC Anda, jadi bisa diuji seperti biasa.
Jalur ESC/POS hanya bisa diuji bila printer memakai port LAN: isi `KIOSK_PRINTER_HOST` (IP printer) di `.env.docker`, lalu

```
docker compose exec app php artisan kiosk:print-test
docker compose exec app php artisan kiosk:print-work --once
```

## 8. Perintah sehari-hari

```
docker compose up -d                          # nyalakan
docker compose down                           # matikan (data database tetap)
docker compose logs -f app                    # log Apache/PHP
docker compose exec app tail -f storage/logs/laravel.log
docker compose exec app php artisan <perintah>
docker compose exec app composer install      # setelah composer.json/lock berubah
docker compose exec db mysql -uroot -proot antrian_mpp     # konsol database
docker compose exec db mysql -uroot -proot -e "SELECT VERSION()"
```

Mengulang dari nol (menghapus SELURUH data container, bukan data XAMPP):

```
docker compose down -v
```

lalu ulangi langkah 3 sampai 9 di bagian 2.

Setelah itu, bila hendak mengimpor data lama, lihat bagian 3.

## 9. Masalah umum

- **`manifest for mariadb:10.1.37 not found`**: ganti `image:` di `docker-compose.yml` menjadi `mariadb:10.1` (atau `mariadb:10.2` untuk menguji versi lebih baru).
- **Mac Apple Silicon**: MariaDB 10.1 tidak punya image arm64; `platform: linux/amd64` sudah diatur dan berjalan lewat emulasi (lebih lambat).
- **Halaman 500 / "Permission denied" pada storage**: ulangi `docker compose exec app chmod -R 777 storage bootstrap/cache`.
- **`No application encryption key`**: `APP_KEY` di `.env.docker` masih kosong (langkah 5), lalu `docker compose up -d --force-recreate app`.
- **`SQLSTATE[HY000] [2002]`**: database belum sehat; tunggu `docker compose ps` menunjukkan `healthy`, dan pastikan `DB_HOST=db` di `.env.docker`.
- **Aplikasi memakai `.env` XAMPP**: tidak. Variabel dari `.env.docker` selalu menang atas `.env` yang ikut terpasang dari folder project.
- **Perbedaan dari produksi**: PHP 7.3 versi terakhir (bukan 7.3.0), Linux (bukan Windows Server 2012 R2), Apache Debian (bukan XAMPP), MariaDB 10.1.37 sama. Spike di server asli tetap diperlukan (Task Scheduler, TLS keluar, printer, TV).
