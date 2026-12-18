# Issue: Cetak struk kiosk tanpa dialog, dua jalur (Chrome `--kiosk-printing` dan ESC/POS)

**Status:** kode dan tes otomatis selesai (130 tes lulus). **Belum teruji pada printer fisik**: tugas 1 (gerbang ESC/POS) dan uji fisik tugas 8 menunggu IP printer dan PC kiosk. Bagian 6 memuat tanda selesai per tugas.
**Dampak:** kiosk (`resources/views/kiosk/tiket.blade.php`), server, PC kiosk.

## 1. Masalah

Setelah nomor terbit, halaman tiket kiosk memanggil `window.print()`. Jika Chrome tidak dijalankan dengan flag `--kiosk-printing`, dialog cetak muncul dan menutupi layar kiosk. Dialog tidak bisa dimatikan dari kode web; itu fitur peramban.

Jalan keluar yang sudah ada: Chrome dibuka lewat `deploy/chrome-kiosk.bat.example` (flag `--kiosk-printing`, printer bawaan Windows = printer struk). Rancangan ini menambah jalur kedua yang tidak bergantung pada peramban.

## 2. Tujuan

1. Dialog cetak tidak pernah tampil di kiosk.
2. Jika Chrome dibuka lewat `.bat` (flag aktif), struk dicetak lewat peramban seperti sekarang.
3. Jika tidak, struk dicetak lewat ESC/POS (perintah mentah ke printer thermal).
4. Satu tiket dicetak lewat satu jalur saja (tidak ada struk ganda).
5. Isi struk didefinisikan di satu tempat agar kedua jalur tidak berbeda.

Bukan tujuan: mendeteksi kertas habis atau printer mati secara andal (lihat Risiko).

## 3. Fakta yang sudah diperiksa

- Library: **mike42/escpos-php**. Versi terbaru (v5.0) butuh PHP 8.2, tidak cocok dengan produksi (PHP 7.3.0). **v4.0 butuh PHP >= 7.3.0**, ext `json`, `intl`, `zlib`, dan `mike42/gfx-php ^0.6`. Sumber: metadata Composer.
- `intl` sering tidak aktif di XAMPP; harus dicek di server dan PC kiosk.
- Printer di PC ini bernama `POS80` dan sudah menjadi printer bawaan Windows.
- Library berjalan di PHP, sedangkan printer terpasang di PC kiosk (bukan di server).

## 4. Keputusan dan hal yang masih terbuka

| # | Pertanyaan | Jawaban |
|---|---|---|
| 1 | Apakah iWare XS-80 menerima ESC/POS? | **Belum diketahui.** Inilah alasan memakai dua jalur: jalur Chrome tetap berfungsi bila ESC/POS ternyata tidak cocok. Diuji dulu (tugas 1) sebelum jalur ESC/POS dibangun penuh |
| 2 | Apakah XS-80 punya port LAN? | **Ya.** Printer bisa dikirimi data langsung ke `IP:9100` (`NetworkPrintConnector`), tanpa melewati spooler Windows dan tanpa berbagi printer lewat SMB |
| 3 | Apakah PC kiosk boleh menjalankan PHP dan project? | **Ya** |
| 4 | Jalur bawaan tanpa penanda | **ESC/POS** (mengikuti saran). `.bat` yang memakai flag menambahkan `cetak=chrome` |

Syarat tambahan dari jawaban 2: printer harus punya alamat IP tetap (atau reservasi DHCP) dan port 9100 harus terjangkau dari mesin yang mengirim.
## 5. Rancangan

### 5.1 Memilih jalur

Halaman web tidak bisa mendeteksi flag `--kiosk-printing`, jadi penanda diberikan sendiri.

- `.bat` menambahkan `&cetak=chrome` pada alamat kiosk. Halaman menyimpan nilai itu di `sessionStorage` agar tetap berlaku di semua halaman kiosk.
- Ada penanda: jalur **Chrome** (`window.print()` seperti sekarang, tanpa pekerjaan cetak di server).
- Tidak ada penanda: jalur **ESC/POS** (server membuat pekerjaan cetak, halaman tidak memanggil `window.print()`).
- Bawaan tanpa penanda dipilih ESC/POS supaya kalau penanda hilang, yang terjadi bukan dialog.

Alternatif: pilihan di Admin > Pengaturan (`kiosk_print_mode` = `browser` atau `escpos`). Lebih jelas dan bisa diubah tanpa menyentuh PC kiosk, tetapi tidak mengikuti cara Chrome dibuka. Keputusan diambil sebelum implementasi.

Batasan: penanda hanya menyatakan flag dipakai, tidak membuktikannya. `.bat` yang memakai penanda harus selalu memakai flag.

### 5.2 Satu sumber isi struk

Buat kelas (misalnya `App\Support\Receipt`) yang menghasilkan daftar baris dari tiket:

- judul "MPP Kota Parepare", nama layanan, nomor, baris prioritas (bila ada), "Pendaftaran online" (bila sumber online), tanggal dan jam WITA, garis pemisah, "Di depan Anda", dua baris petunjuk.
- `kiosk/tiket.blade.php` memakai daftar ini untuk blok `.receipt` (tampilan tetap diatur CSS).
- Pembuat ESC/POS memakai daftar yang sama (tampilan diatur perintah printer).

Yang tetap dua: tampilan (CSS vs perintah ESC/POS). Teks dan urutan baris satu.

### 5.3 Jalur ESC/POS: antrean cetak (cara C)

Pola yang sama dengan `wa_outbox`.

Tabel `print_jobs` (migrasi baru):

| Kolom | Catatan |
|---|---|
| id | |
| ticket_id | FK `tickets`, UNIQUE (satu tiket, satu pekerjaan; mencegah cetak ganda) |
| status | `PENDING`, `PRINTING`, `DONE`, `FAILED` (varchar, bukan ENUM) |
| attempts | jumlah percobaan cetak (maksimum 3) |
| claimed_at | untuk mengambil ulang pekerjaan yang macet |
| printed_at | |
| last_error | |
| created_at | |

Alur:

1. Tiket terbit di kiosk (`KioskController::store` dan `scan`) dan penanda Chrome tidak ada: buat baris `print_jobs` `PENDING` di transaksi yang sama dengan tiket.
2. Pekerja di PC kiosk mengambil pekerjaan secara atomik (`UPDATE ... WHERE status='PENDING'` lalu cek jumlah baris, pola seperti `OutboxWorker`), membuat byte ESC/POS dari `Receipt`, mencetak ke printer lokal, lalu menandai `DONE`. Gagal: `attempts+1`, jeda ulang, maksimum 3, lalu `FAILED`.
3. Pekerjaan `PRINTING` lebih dari 60 detik dianggap macet dan dikembalikan ke `PENDING`.
4. Pekerjaan kedaluwarsa (lebih dari 10 menit) tidak dicetak, sejalan dengan batas 10 menit halaman tiket kiosk.

Cara pekerja memperoleh pekerjaan: **C1**, `php artisan kiosk:print-work` dijalankan di PC kiosk (PHP dan project boleh dipasang di sana) dan membaca database server. Butuh akses MariaDB dari PC kiosk; bila tidak diizinkan, ganti ke **C2** (pekerja memanggil endpoint HTTP berkunci `kiosk_key`: `GET /kiosk/print/next`, `POST /kiosk/print/{id}/done`). C1 dipilih lebih dulu karena paling sederhana.

Sambungan pekerja ke printer dipilih lewat konfigurasi `.env` di PC kiosk:

- `KIOSK_PRINTER_DRIVER=network` (disarankan, karena XS-80 punya port LAN): `NetworkPrintConnector(KIOSK_PRINTER_HOST, 9100)`. Tanpa spooler Windows.
- `KIOSK_PRINTER_DRIVER=windows`: `WindowsPrintConnector(KIOSK_PRINTER_NAME)` (misalnya `POS80`), bila port LAN tidak dipakai.

Mengirim langsung dari server ke `IP:9100` tanpa pekerja di PC kiosk dimungkinkan, tetapi tidak dipilih: kegagalan sambungan terjadi di dalam permintaan kiosk, dan tidak ada percobaan ulang.

### 5.4 Halaman tiket kiosk

- Jalur Chrome: perilaku sekarang (`window.print()` sekali per tiket).
- Jalur ESC/POS: tidak memanggil `window.print()`. Layar tetap menampilkan "Nomor Anda" dan hitung mundur 10 detik.
- Teks layar menyesuaikan: "Struk sedang dicetak" tetap benar untuk keduanya, tetapi ditambah petunjuk "Bila struk tidak keluar, hubungi petugas" karena kegagalan cetak ESC/POS tidak selalu terdeteksi.

### 5.5 Observasi

- Admin > Monitor: jumlah `print_jobs` `PENDING`/`FAILED` hari ini.
- Perintah artisan untuk mencetak ulang satu tiket atau menampilkan pekerjaan gagal.

### 5.6 Pengujian

- PHPUnit: `Receipt` (isi baris sesuai tiket biasa, prioritas, online); pembuatan `print_jobs` hanya pada jalur ESC/POS; satu tiket tidak punya dua pekerjaan; klaim atomik (dua pekerja, satu menang); pekerjaan macet diambil ulang; pekerjaan kedaluwarsa tidak dicetak.
- Pembuat byte ESC/POS diuji dengan `DummyPrintConnector` (tanpa printer).
- Uji fisik di PC kiosk: tiga tiket berturut-turut, struk terpotong benar, tanpa dialog, kedua jalur.

## 6. Tugas

1. [ ] **Gerbang (menunggu IP printer; skrip siap: `php artisan kiosk:print-test`):** skrip PHP kecil di PC kiosk mencetak struk uji ke `IP:9100` (dan lewat `POS80`) dengan `escpos-php` v4.0: teks, rata tengah, ukuran besar, potong. Bila hasilnya tidak benar, jalur ESC/POS tidak dibangun dan kiosk memakai jalur Chrome saja.
2. [ ] (menunggu Bapak/Ibu) Tetapkan IP tetap printer, buka akses MariaDB dari PC kiosk (C1) dan pasang PHP dan project di PC kiosk.
3. [x] Tambah ext `intl` dan `zlib` ke `spike:check` dan `SPIKE_HARI_1.md`; tambah `mike42/escpos-php:^4.0` ke composer (cek terhadap platform PHP 7.3.0).
4. [x] Buat `Receipt` dan ubah `kiosk/tiket.blade.php` memakainya.
5. [x] Migrasi `print_jobs`, model, dan pembuatan pekerjaan di `KioskController`.
6. [x] Pembuat ESC/POS dan pekerja cetak (`kiosk:print-work`), plus `deploy/kiosk-print-work.bat.example`.
7. [x] Penanda `cetak=chrome` di `deploy/chrome-kiosk.bat.example` dan penanganannya di halaman kiosk.
8. [~] Tes otomatis selesai (PrintTest, 11 tes); uji fisik menunggu.
9. [x] Perbarui PRD (6.5 dan bagian kiosk), ERD (tabel `print_jobs`, migrasi ke-17), `SPIKE_HARI_1.md` (DESIGN.md tidak berubah: tampilan layar kiosk sama).

### Tambahan: cetak ulang (diminta setelah rancangan ini)

Struk yang tidak keluar tidak selalu terdeteksi, jadi kiosk punya cetak ulang: pindai ulang QR online, atau tombol "Cetak ulang" dengan pilih layanan dan ketik nomor. Detail di PRD 4.13 dan ERD 3.14d. Selesai dan teruji otomatis.

## 7. Risiko

- **Kegagalan cetak tak terdeteksi:** spooler Windows tidak melaporkan kertas habis atau printer mati dengan andal; layar kiosk bisa menampilkan nomor tanpa struk. Mitigasi: pesan petunjuk di layar, pekerjaan `FAILED` terlihat di Monitor, cetak ulang oleh petugas.
- **Dua definisi tampilan struk** (CSS dan ESC/POS) bisa melenceng. Mitigasi: satu sumber isi (5.2) dan uji fisik kedua jalur.
- **Proses tambahan di PC kiosk** (pekerja cetak) harus tetap hidup. Mitigasi: dijalankan dari Startup atau tugas terjadwal dengan mulai ulang otomatis.
- **Penanda salah:** `cetak=chrome` ada tetapi flag tidak dipakai, dialog muncul. Mitigasi: penanda hanya ada di `.bat` yang memakai flag.
- **Printer tidak mendukung ESC/POS** (pertanyaan 1, belum diketahui): jalur ESC/POS tidak bisa dibangun; tetap pakai jalur Chrome saja. Karena itu tugas 1 adalah gerbang sebelum pekerjaan lain.
- **Alamat IP printer berubah** atau PC kiosk kehilangan jaringan: struk tidak keluar. Mitigasi: IP tetap, pekerjaan `FAILED` terlihat di Monitor.

## 8. Urutan kerja

1. Uji `deploy/chrome-kiosk.bat.example` (jalur Chrome) di kiosk. Jalur ini sudah ada dan menjadi cadangan.
2. Kerjakan tugas 1 (gerbang ESC/POS). Hasilnya menentukan apakah jalur ESC/POS dilanjutkan.
3. Jika lolos, kerjakan tugas 3 sampai 9. Jika tidak, tutup issue ini dengan jalur Chrome saja.
