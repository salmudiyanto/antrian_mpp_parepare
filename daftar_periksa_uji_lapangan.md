# Daftar Periksa Uji Lapangan: Antrean MPP Parepare

Dipakai di server production dan perangkat asli. Skenario fungsional per modul ada di [fungsional_testing.md](fungsional_testing.md); berkas ini fokus pada hal yang **belum terbukti** oleh tes otomatis: server, perangkat keras, jaringan, dan suara.
Centang `[x]` bila lulus. Bila gagal, tulis gejala dan pesan galat di kolom catatan.

Urutan yang disarankan: **A → B → C → D → E → F → G → H**. Bagian A dan B menentukan go/no-go; jangan lanjut ke perangkat bila keduanya belum lulus.

---

## A. Server production (Hari 1: go/no-go stack)

Panduan rinci: [SPIKE_HARI_1.md](SPIKE_HARI_1.md).

| # | Periksa | Cara | Lulus bila | OK | Catatan |
|---|---|---|---|---|---|
| A1 | Versi PHP | `php -v` | 7.3.x | [ ] | |
| A2 | Ekstensi PHP | `php -m` | ada: pdo_mysql, mbstring, openssl, intl, zip/zlib, fileinfo, curl | [ ] | |
| A3 | MariaDB | `SELECT VERSION();` | 10.1.x, karakter set utf8mb4 | [ ] | |
| A4 | Unduh dependensi | `composer install --no-dev --optimize-autoloader` | selesai tanpa galat | [ ] | |
| A5 | `.env` | salin `.env.example`, isi DB, `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`, lalu `php artisan key:generate` | halaman tidak menampilkan jejak galat | [ ] | |
| A6 | Migrasi | `php artisan migrate --force` | semua migrasi sukses di MariaDB 10.1 | [ ] | |
| A7 | Data awal | `php artisan db:seed` (setelan dan admin; data contoh hanya di lingkungan non-production) | bisa login admin | [ ] | |
| A8 | Hak tulis | folder `storage` dan `bootstrap/cache` | unggah pengumuman dan log tidak galat | [ ] | |
| A9 | Cache produksi | `php artisan config:cache`, `route:cache`, `view:cache` | halaman utama tetap tampil | [ ] | |
| A10 | Uji kunci baris | `php artisan queue:concurrency-check` (pada database `_scratch`, bukan data asli) | 0 nomor ganda | [ ] | |
| A11 | Batas unggah | `php -i` cari `upload_max_filesize` dan `post_max_size` | cukup untuk video (mis. 64M) dan unggahan video 30–50 MB berhasil | [ ] | |
| A12 | HTTPS keluar | dari server, akses alamat gateway WA | tidak ada galat sertifikat (`cacert.pem`) | [ ] | |
| A13 | Zona waktu | `php artisan tinker` → `now()` | Asia/Makassar, sama dengan jam Windows | [ ] | |
| A14 | Alamat publik | buka `/` dari HP lewat data seluler | halaman layanan tampil | [ ] | |
| A15 | Alamat LAN | buka `http://IP-server/…` dari PC kios dan TV | tampil (kios tetap hidup walau internet putus) | [ ] | |

## B. Alur inti end-to-end (satu layanan, dua loket)

Siapkan: 1 layanan dengan 2 loket, 2 akun operator, 1 admin.

| # | Periksa | Lulus bila | OK | Catatan |
|---|---|---|---|---|
| B1 | Admin membuat layanan + loket + jadwal | layanan tampil di `/` dan kios | [ ] | |
| B2 | Dua operator memilih loket berbeda | loket yang sama tidak bisa dipilih dua orang | [ ] | |
| B3 | 10 tiket walk-in dari kios, 3 online | semua masuk antrean yang sama, nomor berurutan | [ ] | |
| B4 | Dua operator menekan Panggil berikutnya bersamaan | tidak ada nomor terpanggil ganda | [ ] | |
| B5 | Tiket prioritas (lewat petugas di kios) | dipanggil duluan, setelah 3 prioritas berturut-turut 1 reguler dipanggil | [ ] | |
| B6 | Setelah memanggil prioritas, nomor berikutnya | **chip "Prioritas" di TV hanya muncul untuk tiket prioritas** (perbaikan bug 1) | [ ] | |
| B7 | Panggil ulang, Mulai, Selesai, Lewati, Terlewat | status dan daftar benar, panggil ulang maksimal sesuai setelan | [ ] | |
| B8 | Tutup Nomor oleh operator | kios dan web berhenti menerbitkan, tiket yang ada tetap dilayani | [ ] | |
| B9 | Tutup Loket saat ada tiket aktif | ditolak sampai tiket selesai | [ ] | |
| B10 | Jam istirahat layanan | tombol panggil nonaktif dengan penjelasan, aktif lagi setelah jam istirahat | [ ] | |
| B11 | Tiket digital pemohon | halaman `/tiket/{token}` berubah otomatis saat dipanggil | [ ] | |

## C. Kios (PC Windows 11 + layar sentuh)

Memakai `deploy/chrome-kiosk.bat` (salin dari `.example`, isi alamat dan kunci kios).

| # | Periksa | Lulus bila | OK | Catatan |
|---|---|---|---|---|
| C1 | Jalankan bat | Chrome langsung layar penuh tanpa bilah alamat | [ ] | |
| C2 | Alamat tanpa kunci | ditolak | [ ] | |
| C3 | Sentuh: pilih layanan → jenis → tiket | semua tombol mudah ditekan jari, tidak ada bagian terpotong (termasuk halaman cetak ulang) | [ ] | |
| C4 | Tiket tercetak | struk 80 mm keluar **tanpa dialog cetak**, terpotong otomatis, QR dan nomor terbaca | [ ] | |
| C5 | Cetak ulang | struk ulang tercetak; setelah 3 kali ditolak | [ ] | |
| C6 | Kamera menyala | tanpa pertanyaan izin (flag `--use-fake-ui-for-media-stream`) | [ ] | |
| C7 | Pindai QR dari HP (layar terang) | nomor tercetak ≤ 5 detik | [ ] | |
| C8 | Pindai QR dari HP (layar redup, dan ada silau lampu) | terbaca; catat jarak terbaik | [ ] | |
| C9 | QR yang sama dipindai lagi | menjadi cetak ulang, bukan nomor baru | [ ] | |
| C10 | Printer kehabisan kertas / dicabut | kios menampilkan pesan, tidak macet | [ ] | |
| C11 | Cabut kabel internet server | kios tetap bisa menerbitkan nomor lewat LAN | [ ] | |

**Jalur ESC/POS** (hanya bila Chrome print tidak dipakai): jalankan `php artisan kiosk:print-test` di PC kios sebelum apa pun. Jika printer tidak menerima ESC/POS, tetap pakai jalur Chrome (`cetak=chrome`).

## D. Layar TV

Memakai `deploy/chrome-tv.bat`.

| # | Periksa | Lulus bila | OK | Catatan |
|---|---|---|---|---|
| D1 | Layar penuh dan resolusi | semua layanan dan nomor terbaca dari jarak ruang tunggu | [ ] | |
| D2 | Panggilan baru | nomor besar, kuning hanya pada nomor yang dipanggil | [ ] | |
| D3 | Bel peringatan | `pengumuman.mpeg` terdengar sebelum nomor | [ ] | |
| D4 | Rekaman suara | "nomor antrian, a, nol, satu, tujuh, loket, tiga" terdengar utuh, jeda wajar, volume sama | [ ] | |
| D5 | Semua huruf kode layanan | A–L (dan N, setelah `n.mp3` ditambahkan) terdengar benar | [ ] | |
| D6 | Nomor loket 10, 11, 12 | terdengar "sepuluh", "sebelas", "dua belas" | [ ] | |
| D7 | Dua panggilan beruntun | tidak bertabrakan, diputar berurutan | [ ] | |
| D8 | Panggilan lama (basi) | tidak diumumkan ulang setelah TV dimuat ulang | [ ] | |
| D9 | Suara otomatis tanpa klik | berbunyi setelah bat dijalankan (flag autoplay); tidak muncul peringatan suara | [ ] | |
| D10 | Pengumuman gambar | tayang sesuai "lama tayang" | [ ] | |
| D11 | Pengumuman video | tayang sampai selesai lalu berpindah, tanpa suara | [ ] | |
| D12 | Unggah, nonaktifkan, hapus pengumuman | TV mengikuti perubahan ≤ 1 menit tanpa muat ulang manual | [ ] | |
| D13 | TV dibiarkan 4 jam | tidak membeku, memori stabil, tetap memperbarui | [ ] | |
| D14 | Server dimatikan lalu dinyalakan | TV pulih sendiri | [ ] | |

## E. Laptop loket (operator)

| # | Periksa | Lulus bila | OK | Catatan |
|---|---|---|---|---|
| E1 | Login dan pilih loket | berhasil di Chrome standar | [ ] | |
| E2 | Alur satu tiket penuh | panggil → mulai → selesai tanpa kebingungan | [ ] | |
| E3 | Tombol "Panggil berikutnya" | aktif/nonaktif mengikuti keadaan antrean | [ ] | |
| E4 | Daftar kanan | terbarui otomatis tiap 5 detik | [ ] | |
| E5 | Laptop tidur atau Wi-Fi putus sebentar | halaman pulih, tidak ada panggilan ganda | [ ] | |
| E6 | Tampilan di layar laptop loket | tidak ada bagian terpotong pada 1366×768 | [ ] | |

## F. Web pemohon (HP)

| # | Periksa | Lulus bila | OK | Catatan |
|---|---|---|---|---|
| F1 | Daftar online dari HP (Android dan iPhone) | QR muncul jelas dan bisa dipindai kios | [ ] | |
| F2 | Layanan tutup atau hari libur | pendaftaran ditolak dengan penjelasan | [ ] | |
| F3 | Pendaftaran berulang dari satu IP | dibatasi sesuai `online_rate_limit_per_hour` | [ ] | |
| F4 | Tiket digital | memperbarui status dan loket sendiri | [ ] | |

## G. WhatsApp (bila diaktifkan)

| # | Periksa | Lulus bila | OK | Catatan |
|---|---|---|---|---|
| G1 | `php artisan wa:test` ke nomor sendiri | pesan masuk | [ ] | |
| G2 | Task Scheduler menjalankan `wa:work` tiap menit | dengan opsi "jangan mulai instance baru"; antrean WA terkirim | [ ] | |
| G3 | Gateway dimatikan | pemanggilan tetap cepat, pesan menunggu dan dikirim ulang, log menandai gagal | [ ] | |
| G4 | Halaman Log WA | pesan gagal bisa dikirim ulang | [ ] | |

## H. Admin, laporan, keamanan

| # | Periksa | Lulus bila | OK | Catatan |
|---|---|---|---|---|
| H1 | Akun per peran | operator tidak bisa membuka `/admin`; pimpinan dan kepala MPP hanya baca | [ ] | |
| H2 | Monitor live | angka sesuai kenyataan di loket | [ ] | |
| H3 | Laporan harian dan unduh CSV | angka cocok dengan hitungan manual; CSV terbuka benar di Excel (pemisah titik koma) | [ ] | |
| H4 | Ubah nama loket di admin | loket yang sedang dipakai tidak bisa dinonaktifkan | [ ] | |
| H5 | Halaman TV dan tiket | tidak menampilkan nama atau nomor WA pemohon | [ ] | |
| H6 | `APP_DEBUG=false` | halaman galat tidak membocorkan jejak, `.env` tidak bisa diunduh lewat URL | [ ] | |
| H7 | Kunci kios | berbeda dari kunci uji lokal; bisa diganti dengan `php artisan kiosk:key` | [ ] | |
| H8 | Pencadangan database | ada jadwal `mysqldump` harian dan satu kali uji pulihkan | [ ] | |
| H9 | Ganti kata sandi akun bawaan | tidak ada akun contoh dengan kata sandi bawaan di production | [ ] | |

## Ringkasan kelulusan

| Bagian | Lulus | Gagal | Tanggal | Penguji |
|---|---|---|---|---|
| A Server | | | | |
| B Alur inti | | | | |
| C Kios | | | | |
| D TV | | | | |
| E Loket | | | | |
| F Pemohon | | | | |
| G WhatsApp | | | | |
| H Admin dan keamanan | | | | |

Soft-launch hanya bila A, B, C, D, dan E lulus penuh dan kegagalan di F, G, H sudah punya rencana perbaikan.
