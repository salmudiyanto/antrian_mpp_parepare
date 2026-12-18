# Rencana & Skenario Pengujian Fungsional (Functional Testing Plan)
**Aplikasi:** Sistem Antrian MPP Parepare  
**Lingkup:** Pengambilan Antrian Online (Pemohon), Kiosk, Layar TV, Operator Loket, Admin, dan Laporan.

---

## 1. Tujuan & Persiapan Lingkungan
Memastikan seluruh alur utama aplikasi berjalan sesuai kebutuhan operasional MPP, mulai dari pengambilan nomor antrian hingga pelaporan.

### Prasyarat Pengujian
- **Database:** Sudah dijalankan migrasi dan *seeder* awal (akun Admin, Operator, Pimpinan/Kepala MPP, data Layanan, Loket, dan Jadwal).
- **Peran Pengguna (Role):**
  - **Publik / Pemohon** (tanpa login)
  - **Kiosk** (akses `/kiosk` sesuai middleware `kiosk`)
  - **Operator** (`User::ROLE_OPERATOR`)
  - **Admin** (`User::ROLE_ADMIN`)
  - **Kepala MPP / Pimpinan** (`User::ROLE_KEPALA_MPP` / `User::ROLE_PIMPINAN`)
- **Perangkat / Simulasi:** Browser terpisah (atau mode *incognito*) untuk memisahkan sesi Admin, Operator, Kiosk, dan TV.

---

## 2. Skenario Pengujian per Modul

### A. Pengambilan Antrian Online (Pemohon)
**Rute terkait:** `/`, `/ambil/{service}`, `/daftar/{token}`, `/tiket/{token}`

| ID | Skenario | Langkah Pengujian | Hasil yang Diharapkan |
| :--- | :--- | :--- | :--- |
| **ONL-01** | Lihat daftar layanan publik | Buka `/` | Daftar layanan tampil beserta status buka/tutup dan estimasi/antrian saat ini. |
| **ONL-02** | Ambil antrian online (Normal) | Pilih layanan yang buka (`/ambil/{service}`), isi data pemohon yang valid, lalu submit | Tiket berhasil dibuat, pemohon diarahkan ke halaman tiket digital *live* (`/tiket/{token}` atau `/daftar/{token}`) dengan nomor antrian & QR Code. |
| **ONL-03** | Validasi input form | Submit form `/ambil/{service}` dengan field wajib kosong atau format nomor WA tidak valid | Sistem menolak dan menampilkan pesan validasi yang jelas tanpa membuat tiket. |
| **ONL-04** | Layanan tutup / di luar jadwal / hari libur | Coba akses atau submit `/ambil/{service}` pada layanan yang sedang ditutup atau di luar jam operasional | Sistem menolak pengambilan antrian dan menampilkan informasi layanan tutup/libur. |
| **ONL-05** | Pembaruan tiket digital *live* | Buka `/tiket/{token}`, lalu minta Operator memanggil nomor tersebut | Status pada halaman tiket pemohon berubah secara otomatis (*polling* `/tiket/{token}/data`) dari menunggu menjadi dipanggil beserta informasi loket. |

---

### B. Kiosk
**Rute terkait:** `/kiosk`, `/kiosk/layanan/{service}`, `/kiosk/scan`, `/kiosk/cetak-ulang`, `/kiosk/tiket/{token}`

| ID | Skenario | Langkah Pengujian | Hasil yang Diharapkan |
| :--- | :--- | :--- | :--- |
| **KSK-01** | Akses halaman utama Kiosk | Buka `/kiosk` | Tampil daftar layanan yang tersedia untuk pengambilan tiket di tempat. |
| **KSK-02** | Ambil tiket langsung di Kiosk | Pilih layanan (`/kiosk/layanan/{service}`) dan konfirmasi pengambilan tiket | Nomor tiket baru terbentuk, halaman tiket `/kiosk/tiket/{token}` tampil, dan *print job* tercetak (atau tercatat di `print_jobs`). |
| **KSK-03** | Scan QR pendaftaran online | Lakukan scan/input token pendaftaran online pada `/kiosk/scan` | Sistem memvalidasi token, mengonfirmasi kehadiran/tiket, dan memproses cetak tiket fisik. |
| **KSK-04** | Scan QR tidak valid / kedaluwarsa | Input token acak atau token yang sudah digunakan pada `/kiosk/scan` | Sistem menampilkan pesan error yang sesuai dan tidak mencetak tiket ganda. |
| **KSK-05** | Cetak ulang tiket | Buka `/kiosk/cetak-ulang`, masukkan nomor tiket/data yang valid, lalu submit | Tiket berhasil dicetak ulang dan status cetak ulang tercatat di database. |

---

### C. Layar TV Ruang Tunggu
**Rute terkait:** `/tv`, `/tv/data`, `/media/pengumuman/{announcement}`

| ID | Skenario | Langkah Pengujian | Hasil yang Diharapkan |
| :--- | :--- | :--- | :--- |
| **TV-01** | Tampilan awal TV | Buka `/tv` | Menampilkan daftar panggilan aktif (maksimal 4 terakhir), status layanan, dan media pengumuman. **Tidak ada** nama/nomor WA pemohon yang tampil. |
| **TV-02** | Panggilan baru & audio | Saat `/tv` terbuka, Operator memanggil tiket baru | `/tv/data?since=...` menerima event `CALLED`, tampilan loket & nomor tiket terbarui, dan suara/bel panggilan berbunyi. |
| **TV-03** | Panggil ulang (*Recall*) | Operator menekan "Panggil Ulang" pada tiket yang sedang dipanggil | `/tv/data?since=...` menerima event `RECALLED` dan TV membunyikan ulang panggilan tersebut. |
| **TV-04** | Refresh halaman TV | Muat ulang (F5) halaman `/tv` setelah ada beberapa panggilan | TV hanya mengambil kursor terbaru tanpa membunyikan ulang panggilan lama. |
| **TV-05** | Media pengumuman | Aktifkan pengumuman bergambar/video di Admin, lalu cek `/tv` | Media pengumuman tampil melalui `/media/pengumuman/{announcement}` dengan benar. |

---

### D. Operator Loket
**Rute terkait:** `/operator`, `/operator/loket`, `/operator/panggil`, `/operator/tiket/{ticket}/*`

| ID | Skenario | Langkah Pengujian | Hasil yang Diharapkan |
| :--- | :--- | :--- | :--- |
| **OPR-01** | Login & pilih loket | Login sebagai Operator (`/masuk`), lalu pilih loket (`/operator/loket`) | Sesi loket aktif (`counter_sessions`), operator masuk ke dashboard `/operator`. |
| **OPR-02** | Panggil antrian berikutnya | Klik "Panggil" (`/operator/panggil`) saat ada antrian menunggu | Sistem memanggil tiket dengan prioritas/urutan yang sesuai, status menjadi `CALLED`, dan event tercatat. |
| **OPR-03** | Panggil ulang | Klik "Panggil Ulang" (`/operator/tiket/{ticket}/panggil-ulang`) | Event `RECALLED` tercatat dan memicu notifikasi ke TV. |
| **OPR-04** | Mulai & Selesai layanan | Klik "Mulai" (`/mulai`), lalu "Selesai" (`/selesai`) | Status tiket berubah berurutan hingga selesai, waktu layanan tercatat. |
| **OPR-05** | Lewati, Turunkan, & Sisipkan | Uji aksi `/lewati`, `/turunkan`, dan `/sisipkan` pada tiket | Status/urutan antrian berubah sesuai aturan masing-masing aksi dan tercatat di log. |
| **OPR-06** | Update nama pemohon | Ubah nama pemohon pada tiket (`/operator/tiket/{ticket}/nama`) | Nama pemohon pada tiket terbarui. |
| **OPR-07** | Tutup/Buka Nomor & Loket | Uji `/nomor/tutup`, `/nomor/buka`, `/loket/tutup`, `/loket/buka` | Status loket/pengambilan nomor berubah sesuai aksi; diakhiri dengan `/loket/akhiri` saat selesai bertugas. |

---

### E. Admin
**Rute terkait:** `/admin/monitor`, `/admin/layanan`, `/admin/libur`, `/admin/pengumuman`, `/admin/walog`, `/admin/pengguna`, `/admin/pengaturan`

| ID | Skenario | Langkah Pengujian | Hasil yang Diharapkan |
| :--- | :--- | :--- | :--- |
| **ADM-01** | Monitor & kontrol layanan | Buka `/admin/monitor`, uji tutup/buka layanan (`/tutup`, `/buka`) | Status layanan langsung berubah dan berdampak pada Kiosk/Pemohon Online. |
| **ADM-02** | Manajemen Layanan & Loket | Tambah/ubah layanan (`/admin/layanan`), atur jadwal (`/jadwal`), dan tambah/ubah loket | Data layanan, jadwal operasional, dan loket tersimpan dan tampil di Kiosk/Operator. |
| **ADM-03** | Manajemen Hari Libur | Tambah dan hapus tanggal libur di `/admin/libur` | Pada tanggal libur tersebut, pengambilan antrian online/kiosk tidak dapat dilakukan. |
| **ADM-04** | Manajemen Pengumuman | Tambah, ubah, dan hapus pengumuman di `/admin/pengumuman` | Pengumuman aktif tampil di layar TV; pengumuman nonaktif/terhapus tidak tampil. |
| **ADM-05** | Log WhatsApp (`WaLog`) | Buka `/admin/walog` dan uji tombol kirim ulang (`/ulang`) pada pesan gagal | Daftar log WA tampil; kirim ulang memicu proses pengiriman ulang pesan. |
| **ADM-06** | Manajemen Pengguna | Tambah dan ubah user beserta role-nya di `/admin/pengguna` | User baru dapat login sesuai role yang diberikan (Admin/Operator/Pimpinan). |
| **ADM-07** | Pengaturan Aplikasi | Ubah konfigurasi di `/admin/pengaturan` | Perubahan pengaturan tersimpan dan diterapkan oleh sistem. |

---

### F. Laporan
**Rute terkait:** `/laporan`, `/laporan/unduh`

| ID | Skenario | Langkah Pengujian | Hasil yang Diharapkan |
| :--- | :--- | :--- | :--- |
| **LAP-01** | Hak akses laporan | Coba akses `/laporan` sebagai Operator vs Admin/Kepala MPP/Pimpinan | Operator ditolak (403); Admin, Kepala MPP, dan Pimpinan dapat mengakses halaman laporan. |
| **LAP-02** | Filter data laporan | Filter laporan berdasarkan rentang tanggal atau layanan tertentu | Data statistik/tabel yang tampil sesuai dengan filter yang dipilih dan cocok dengan data transaksi tiket. |
| **LAP-03** | Unduh laporan | Klik tombol unduh (`/laporan/unduh`) dengan filter aktif | File laporan berhasil terunduh dengan format yang sesuai dan isi data yang akurat. |

---

## 3. Pengujian Lintas Modul (End-to-End Flow)
1. **Alur Kiosk -> Operator -> TV -> Laporan:**
   - Pemohon mengambil tiket di Kiosk -> Tiket muncul di daftar tunggu Operator -> Operator memanggil -> TV menampilkan & membunyikan panggilan -> Operator menyelesaikan layanan -> Data tiket masuk ke rekap Laporan.
2. **Alur Online -> Kiosk Scan -> Operator -> Pemohon Live:**
   - Pemohon daftar online & dapat QR -> Pemohon scan QR di Kiosk -> Operator memanggil -> Halaman `/tiket/{token}` pemohon ikut terbarui.

---

## 4. Laporan Hasil Pengujian Otomatis (`php artisan test`)
- **Waktu Eksekusi:** 2026-12-17
- **Perintah:** `php artisan test`
- **Status Keseluruhan:** **PASS (136 passed, 0 failed)**
- **Durasi:** `32.03s`

| Test Suite | Modul Terkait | Status |
| :--- | :--- | :--- |
| `Tests\Feature\AdminTest` | Admin | PASS |
| `Tests\Feature\AuthTest` | Autentikasi & Hak Akses | PASS |
| `Tests\Feature\KioskTest` | Kiosk | PASS |
| `Tests\Feature\OperatorPageTest` | Operator Loket | PASS |
| `Tests\Feature\PemohonTest` | Antrian Online (Pemohon) | PASS |
| `Tests\Feature\PrintTest` | Cetak Tiket (ESC/POS & Chrome) | PASS |
| `Tests\Feature\QueueTest` | Logika Antrian | PASS |
| `Tests\Feature\RegistrationTest` | Pendaftaran Online & Scan QR | PASS |
| `Tests\Feature\ReportTest` | Laporan | PASS |
| `Tests\Feature\TvTest` | Layar TV Ruang Tunggu | PASS |
| `Tests\Feature\WaTest` | Notifikasi & Log WhatsApp | PASS |
