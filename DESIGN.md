# DESIGN.md: Antrian MPP Kota Parepare

Arah visual sistem. Dibaca sebelum membangun layar apa pun. Sumber gambar: `design/antrian-mpp-design-system.figcraft`. Token kode: `public/css/tokens.css`.

## Arah

- **Tujuan layar:** orang membaca satu hal dari jauh atau sekilas: nomor saya, nomor yang sedang dipanggil, tombol berikutnya.
- **Pengguna:** pemohon umum (HP), lansia di kiosk (sentuh, tanpa keyboard), petugas loket (tablet/laptop sepanjang hari), orang di ruang tunggu (TV dari jauh).
- **Karakter:** tenang, tegas, terbaca. Papan penunjuk pelabuhan dan karcis, bukan situs pemasaran.
- **Identitas:** Parepare kota pelabuhan. Warna *laut* sebagai utama, huruf bergaya papan transportasi untuk nomor, motif *karcis* (perforasi dan lekuk) sebagai satu-satunya dekorasi.

## Warna

Dua warna inti + satu aksen. Aksen *lampu* (#F2A900) hanya untuk nomor yang sedang DIPANGGIL, selalu sebagai isian dengan teks tinta (8.2:1) atau teks di atas latar TV (7.4:1). Jangan jadi teks atau garis di atas kertas (1.8:1).

| Token | Nilai | Fungsi | Kontras terukur |
|---|---|---|---|
| ink | #14212B | Teks utama | 14.6:1 di atas paper |
| paper | #F5F2EA | Latar halaman | |
| surface | #FFFFFF | Kartu, input | ink 16.4:1 |
| laut | #0E3A52 | Utama: tombol, judul, nomor | 10.8:1 di atas paper; putih di atasnya 12.0:1 |
| laut-tint | #E3EDF2 | Terpilih, dilayani | laut 10.1:1 |
| lampu | #F2A900 | Aksen DIPANGGIL | ink di atasnya 8.2:1 |
| muted | #4F5D68 | Teks sekunder | 6.1:1 di atas paper |
| line-strong | #6B7A86 | Batas input dan kontrol | 3.95:1 di atas paper |
| line | #D9D4C7 | Pemisah dekoratif saja | 1.3:1 |
| ok / ok-bg | #17653F / #DDEFE5 | Selesai | 5.9:1 |
| warn / warn-bg | #7A4E00 / #FFF0CC | Istirahat | 6.4:1 |
| bad / bad-bg | #B3261E / #F8DEDB | Galat, dilewati, ditutup | 5.1:1 |
| tv-bg | #0A2A3D | Latar layar TV | putih 14.9:1 |

Rasio dihitung dengan rumus WCAG 2.1 (skrip PHP lokal). Teks status selalu memakai kata; warna hanya penguat.

## Tipografi

Dua huruf bawaan Windows 10/11 (semua perangkat klien), tanpa CDN:

- **Bahnschrift** (SemiBold, Bold, Bold Condensed): judul dan semua nomor antrian, angka tabular.
- **Segoe UI** (Regular, Semibold): teks antarmuka dan formulir.

| Token | Huruf | Ukuran / baris | Dipakai di |
|---|---|---|---|
| display-tv | Bahnschrift Bold Condensed | 160 / 160 | Nomor dipanggil di TV |
| number-xl | Bahnschrift Bold | 96 / 100 | Tiket digital, struk |
| h1 | Bahnschrift SemiBold | 36 / 44 | Judul halaman |
| h2 | Bahnschrift SemiBold | 28 / 36 | Judul bagian |
| h3 | Segoe UI Semibold | 22 / 30 | Judul kartu |
| body | Segoe UI Regular | 16 / 24 | Isi |
| label | Segoe UI Semibold | 14 / 20 | Label, chip (ukuran terkecil) |
| kiosk-label | Segoe UI Semibold | 28 / 36 | Nama layanan di kiosk |

Kalimat biasa dalam bahasa Indonesia. Tanpa huruf kapital berjarak lebar, tanpa huruf monospace sebagai gaya.

## Bentuk, ruang, sentuh

- Ruang kelipatan 4: 4, 8, 12, 16, 24, 32, 48, 64.
- Sudut: 4 (input, chip), 8 (tombol, kartu), 16 (hanya ubin kiosk).
- Target sentuh: 44 (web HP), 56 (dashboard operator), 120 (ubin kiosk). Tombol kiosk 88.
- Datar. Tidak ada bayangan, kaca buram, cahaya, atau gradien pada permukaan biasa.

## Gerak

- 150 ms untuk perubahan status. Nomor yang baru dipanggil menyala sekali 600 ms di TV, lalu diam.
- Tidak ada animasi berulang, **kecuali running text di TV** (satu-satunya gerak berulang yang diizinkan). Media pengumuman (gambar/video) berganti item tanpa transisi hias. Hormati `prefers-reduced-motion`: token gerak menjadi 0 ms dan running text berganti per kalimat tiap 8 detik.

## Komponen (di file Figma)

Tombol (utama, sekunder, bahaya, nonaktif, fokus, kiosk-prioritas), chip status, tanda prioritas, isian (biasa, fokus, galat), tiket digital, ubin layanan kiosk (buka, istirahat, ditutup), panel operator, banner (peringatan, galat), keadaan kosong, TV sedang dipanggil, sel loket TV (melayani, istirahat, tutup).

## Aturan

**Lakukan**
1. Aksen lampu hanya untuk DIPANGGIL, satu tempat per layar.
2. Status ditulis dengan kata. Prioritas ditandai bintang dan kata "Prioritas", bukan warna.
3. Motif karcis hanya di tiket digital dan struk.
4. Ikon hanya bila menyampaikan arti, dan selalu dengan label.
5. Data kosong tetap kosong atau berlabel contoh. Empty state menyebut sebab dan langkah berikutnya.
6. Semua nomor memakai angka tabular.

**Jangan**
1. Gradien, kaca buram, glow, bayangan lembut pada kartu.
2. Lencana pil di atas judul, lencana "Baru"/"AI", titik status berdenyut.
3. Strip warna di tepi kiri kartu tanpa arti.
4. Emoji, ikon hias, ilustrasi stok, kotak bento, latar grid.
5. Angka, nama, atau umpan aktivitas karangan (tidak ada "John Doe").
6. Aksen kuning sebagai teks atau garis di atas kertas.
7. Warna saja untuk membedakan status atau prioritas.

## Catatan implementasi (Laravel 8, Blade)

- Muat `public/css/tokens.css` lebih dulu, lalu `public/css/app.css` (tanpa build; berkas ini yang dilayani Apache); semua gaya memakai `var(--...)`.
- Struk thermal 80 mm: lebar isi ±72 mm, nomor memakai `number-xl` hitam di atas putih (tanpa warna), tepi perforasi digambar dengan garis putus-putus.
- Kiosk dan TV menjalankan Chrome fullscreen; huruf Bahnschrift dan Segoe UI ada di Windows 10 ke atas.
- **Layar yang sudah dirancang** (file Figma, papan 03-08): Kiosk 1 pilih layanan, Kiosk 2 jenis prioritas, Kiosk 3 nomor Anda (kembali otomatis 10 detik), struk 80 mm, TV ruang tunggu, dan catatan perilaku TV.
- **TV:** kiri area media pengumuman 16:9 (1180×664, tidak dipotong; keterangan judul + deskripsi di bawahnya), kanan kolom "Sedang dipanggil" (aksen lampu, satu-satunya) dan 12 sel status layanan, bawah running text. Sel status memakai kata (Melayani/Tutup/Belum dipanggil). Bila layanan lebih dari 12, sel berganti halaman.
- Media TV diunggah admin; file dilayani dari `storage/app/public/announcements` lewat rute `/media/pengumuman/{id}` (tanpa `storage:link`); video tayang sepanjang durasinya, lama tayang hanya untuk gambar. Video `muted`, Chrome TV memakai `--autoplay-policy=no-user-gesture-required`.
- **Dashboard operator** (papan 09-10, laptop 1440×900, tanpa sidebar karena satu tugas: melayani antrean): bilah atas (loket, layanan, loket), baris kontrol (status Nomor dibuka/Loket aktif + info istirahat + tombol Tutup Nomor/Tutup Loket), kolom kiri "Sedang dilayani" (nomor, tanda prioritas, isian nama wajib, Selesai nonaktif sampai nama tersimpan, Panggil ulang n dari 3, Lewati, Turunkan ke reguler) dan tombol besar "Panggil berikutnya" (nonaktif selama ada tiket aktif atau jam istirahat; aktif berwarna Laut). Kolom kanan: daftar Menunggu sesuai urutan panggilan dan daftar Terlewat dengan "Sisipkan kembali". Tutup Nomor memakai dialog dengan alasan wajib; tombol konfirmasi berwarna bahaya. Teks tiket kiosk tanpa nama ditulis "nama belum diisi", bukan nama karangan.
- **Web pemohon** (papan 11, HP 390×844, satu kolom): (1) pilih layanan, dengan status berupa kata (Buka sampai, Istirahat sampai ... nomor tetap bisa diambil, Libur, Nomor ditutup); layanan tutup berlatar netral tanpa tombol; catatan bahwa nomor prioritas hanya di kiosk; (2) data pemohon, nama dan nomor WA wajib, pesan galat menyebut sebab dan contoh format; (3) tiket digital menunggu: nomor besar, perforasi putus-putus, "Di depan Anda: n orang", nomor yang sedang dipanggil, tanpa estimasi menit (di luar scope); (4) dipanggil: kartu tiket berisi aksen lampu (fill, teks ink) dengan loket dan loket, serta penjelasan panggilan ke n dari 3. Aksen lampu hanya muncul pada layar dipanggil.
- **Web pemohon desktop** (papan 12, 1440×900): konten dibatasi kolom 960 px di tengah, bilah atas Laut. Pilih layanan memakai grid 2 kolom (kartu 472 px); data pemohon memakai formulir putih + ringkasan layanan di samping (360 px); tiket menunggu memakai dua kolom (tiket 520 px dengan nomor 128 px | kartu "Sedang dipanggil" dan keterangan). Aturan status, warna, dan aksen sama dengan versi HP. Layar "dipanggil" versi desktop memakai kartu tiket berisi aksen lampu yang sama dengan versi HP (dipasang di kolom tiket). Breakpoint: satu kolom di bawah 768 px.
- **Admin** (papan 13, desktop 1440×900): navigasi kiri 264 px dikelompokkan (Pantau, Data layanan, Layar dan pesan, Sistem). Halaman aktif ditandai dengan isi Laut + teks putih (bentuk, bukan warna saja). Hanya halaman yang benar-benar ada yang muncul di navigasi. Tiga layar sudah dirancang: Monitor live (tabel layanan: status dengan kata, menunggu, sedang dilayani, loket aktif, tombol Tutup/Buka nomor sebagai override admin), Pengumuman TV (unggah media, daftar playlist dengan urutan, pratinjau, jenis dan lama tayang, jadwal tayang, status Aktif/Terjadwal/Nonaktif), dan Layanan dan jadwal (data layanan + jadwal mingguan dengan jam buka, tutup, dan istirahat per hari; Sabtu-Minggu libur). Data contoh diberi label (`[Judul pengumuman 1]`), bukan nama karangan.
- **Admin, layar lanjutan** (papan 14, kerangka sama): Loket, Hari libur, Log WhatsApp (banner galat bahaya, penyaring status Semua/Gagal/Menunggu/Terkirim, tombol Kirim ulang hanya pada baris gagal, nomor tujuan tersamar di contoh), Laporan (periode, layanan, Unduh CSV; kolom pemohon, online, walk-in, prioritas, rata-rata tunggu dan layanan, tidak hadir; judul tabel berupa pertanyaan yang dijawab), Pengguna dan peran (peran, cakupan layanan, status), Pengaturan (antrean/panggilan dan layar TV/WhatsApp; token gateway tidak ditampilkan), dan Login (galat menyebut sebab; tidak ada pendaftaran mandiri). Angka laporan dan nama pada layar ini adalah contoh tampilan atau penanda `[...]`.
- **Operator, keadaan tambahan** (papan 09, empat keadaan): melayani, dialog Tutup Nomor, jam istirahat, dan dialog Tutup Loket. Saat istirahat layanan: chip "Panggilan dijeda" (warn), banner peringatan menjelaskan bahwa pemohon tetap bisa mengambil nomor, "Panggil berikutnya" nonaktif dengan jam aktif kembali. Dialog Tutup Loket: alasan Istirahat, Keluar loket sebentar, Kendala sistem, Lainnya; konfirmasi berwarna bahaya; tidak bisa dilakukan saat masih ada tiket aktif.
- **Penerapan di kode (Blade, tanpa build):** `public/css/tokens.css` (token), `public/css/app.css` (kelas bersama: `.btn`, `.chip`, `.card`, `.banner`, `.op-*` operator, `.k-*` kiosk, `.pm-*` web pemohon, `.ad-*` admin, `.lp-*` laporan), `public/css/tv.css` (TV; `1rem = 16px` pada lebar 1920 dan ukuran ikut lebar layar). Skrip TV di `public/js/tv.js`. Tidak ada font atau ikon yang dimuat dari luar.
- **Aksen Lampu hanya untuk keadaan DIPANGGIL**, dan di kode muncul di tiga tempat saja: nomor pada panel "Sedang dilayani" operator saat berstatus Dipanggil, kartu "Sedang dipanggil" di TV, dan kartu tiket digital pemohon saat dipanggil. Isian Lampu selalu berteks ink; kiosk dan admin tidak memakainya.
- **Gerak:** satu-satunya gerak berulang adalah teks berjalan di TV (dimatikan bila `prefers-reduced-motion`). Perubahan latar kartu panggilan memakai `--motion-called`. Polling (operator 5 dtk, TV 2,5 dtk, tiket pemohon 5 dtk) memperbarui isi tanpa animasi.
- **Kiosk (implementasi):** tiga langkah seperti papan 03-05; ubin 120 px ke atas, tombol 88 px, "Ambil nomor" 160 px. Struk dicetak dari elemen `.receipt` yang hanya tampil pada `@media print` (hitam di atas putih, ±12 mm ruang kosong di bawah untuk pemotong). Status layanan ditulis dengan kata, bukan hanya warna.
- **QR pendaftaran (implementasi):** halaman setelah mendaftar menampilkan QR hitam di atas putih selebar maksimal 320 px (tanpa warna, tanpa hiasan, agar mudah dipindai), nama dan layanan, masa berlaku, dan tiga langkah. Setelah dipindai halaman berubah menjadi tiket digital. Layar awal kiosk memuat kartu "Sudah daftar online?" dengan teks petunjuk dan pratinjau kamera 240x180 di kanan (kamera AIO membaca QR; tanpa bingkai hias, tanpa animasi). Bila kamera gagal, kartu berubah abu-abu dengan pesan dalam kata. Papan Figma belum menggambar layar QR.
- **Cetak ulang di kiosk (implementasi):** tautan teks bergaris bawah "Struk tidak keluar? Cetak ulang" di bawah kartu pindai QR (bukan tombol, agar tidak bersaing dengan ubin layanan). Layar `/kiosk/cetak-ulang`: langkah 1 memilih layanan (ubin 88 px berisi kode dan nama), langkah 2 papan angka tiga kolom dengan tombol Hapus dan Cetak (tombol Cetak Laut, nonaktif sampai layanan dan nomor terisi). Tampilan nomor berukuran 72 px, bentuk `A-___`. Layar kembali ke awal setelah 60 detik tanpa sentuhan. Tanpa warna Lampu, tanpa ikon. Struk salinan memuat baris tebal "CETAK ULANG (salinan, bukan nomor baru)". Papan Figma belum menggambar layar ini.
- **Web pemohon (implementasi):** satu tata letak responsif, satu kolom di bawah 768 px dan dua kolom di atasnya (kolom 960 px), menggantikan dua papan terpisah (HP dan desktop). Layanan tutup berlatar netral tanpa tombol; keadaan tiket (menunggu, dipanggil, dilayani, selesai, terlewat, dibatalkan) masing-masing punya teks langkah berikutnya.
- **Admin (implementasi), perbedaan dari desain:** Loket tidak menjadi layar terpisah, melainkan bagian dari halaman Layanan dan jadwal (tiga seksi: Data layanan, Jadwal mingguan, Loket). Pengumuman TV memakai angka Urutan, belum seret-lepas. Alamat kiosk ditampilkan di Pengaturan. Laporan memakai kerangka sendiri (bilah atas, tanpa navigasi kiri) agar pimpinan dan kepala MPP, yang tidak memakai menu admin, melihat halaman yang sama; admin punya tombol "Ke admin" dan tautan Laporan di navigasi. Laporan belum memuat grafik; judul tabel menjawab pertanyaan (per layanan, per hari, rincian tiket).
- **Operator (implementasi):** halaman Pilih loket muncul lebih dulu (satu loket satu petugas). Daftar kanan diperbarui otomatis; panel kiri tidak, agar isian nama tidak hilang. Saat jaringan polling gagal, daftar berhenti diperbarui tanpa pemberitahuan.
- Belum didefinisikan: ikon, grafik laporan, keadaan galat jaringan yang terlihat di dashboard operator dan layar TV (saat ini TV mempertahankan tampilan terakhir), dan tampilan cetak laporan.

## Penyelarasan dengan rancangan FigCraft (2026-12-13)
Dibandingkan layar demi layar dengan `design/*.png` (potret layar aplikasi 1920x1080 dan 1440x900 dari Chrome headless, data contoh 12 layanan). Yang diselaraskan:
- **Kiosk (03, 04, 05):** judul + jam dan tanggal di kanan atas; ubin 3 kolom dengan lencana huruf Laut 88 px, nama, dan "Menunggu: n orang"; ubin tutup berlatar netral dengan lencana abu; baris bawah berisi chip hitam "Prioritas: lansia, disabilitas, ibu hamil", teks bantuan, dan tautan cetak ulang; bilah pindai QR (kamera 160x100) tipis di atas daftar. Layar jenis: tiga kartu prioritas hitam berbintang, catatan kuning "Nomor prioritas dipanggil lebih dulu", tombol Kembali. Layar nomor: nomor 300 px tanpa kartu, chip prioritas hitam, kotak info biru, hitung mundur. Teks "Buka sampai" tidak lagi ditampilkan di ubin kiosk (mengikuti rancangan); istirahat tetap ditampilkan.
- **Struk 80 mm (06):** urutan baris mengikuti rancangan (judul, "Mal Pelayanan Publik", garis, "Nomor antrian", nomor, layanan, chip prioritas hitam, "Di depan Anda", tanggal dan jam, garis, petunjuk). Isi dari `App\Support\Receipt`, dipakai oleh HTML dan ESC/POS.
- **TV (07):** bilah judul Laut dengan jam dan tanggal; area pengumuman bergaris putus (kosong) + keterangan; kartu "Sedang dipanggil" berlatar Laut, bingkai dan nomor Lampu, chip Prioritas; sel layanan memakai kata status kecil di atas nomor (nama layanan dihapus dari sel, mengikuti rancangan); teks berjalan berlatar Laut.
- **Web pemohon (11):** judul "Ambil nomor antrean" + tanggal; kartu layanan seluruhnya dapat disentuh dengan lencana huruf, status dan jumlah menunggu; kartu istirahat berbingkai kuning; kartu tutup abu; kartu info prioritas. Persyaratan layanan dipindah ke halaman formulir.
- **Admin (13):** nama aplikasi di sidebar (bilah atas dihapus), nama pengguna dan Keluar di dasar sidebar; Monitor live: ringkasan jumlah layanan, status berupa teks berwarna, kolom "Sedang dilayani" berisi nomor, "Loket aktif n dari m", pembaruan otomatis tiap 3 detik.
- **Operator (09):** bilah atas "Layanan A · nama layanan · Loket n" dengan nama, tanggal, dan jam di kanan.

**Belum diselaraskan:** alur kiosk "Prioritas lebih dulu, lalu pilih layanan" (rancangan 04); aplikasi tetap memilih layanan dulu baru jenis nomor. Layar admin selain Monitor live, formulir dan tiket pemohon, dan keadaan operator selain "melayani" belum dibandingkan satu per satu. Layar yang ditambahkan setelah rancangan (QR pendaftaran, pindai kamera, cetak ulang) belum ada di papan FigCraft.
