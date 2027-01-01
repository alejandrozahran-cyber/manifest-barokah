# Barokah Manifest

Aplikasi internal **Barokah Tour Indonesia** untuk mencatat peserta open trip:
manifest per keberangkatan, status DP/pelunasan otomatis, sisa kursi,
tagihan WhatsApp, laporan untuk manajemen, dan export CSV.

Dibuat sebagai versi sendiri dari kebutuhan yang sama dengan aplikasi
manifest peserta komersial — data peserta milik Barokah, tidak tergantung
vendor, dan fitur bisa disesuaikan dengan cara kerja admin.

## Fitur

- **Login admin** — data peserta hanya tampil setelah login; halaman publik hanya link denah duduk bertoken (kedaluwarsa 30 hari, `noindex`). Login web dibatasi 10 percobaan/menit. Menu **Ganti Password** untuk mengganti password sendiri (token API Flutter ikut dicabut) dan menu **Audit Log** untuk catatan login/CRUD/import/denah/invoice/export/marketing/catatan/backup/ganti password (retensi 365 hari, di-prune terjadwal), menu **Sampah** untuk pulihkan/hapus permanen trip & peserta yang dihapus (soft-delete), dan menu **Token API** untuk melihat & mencabut token aktif.
- **Daftar trip** per keberangkatan: tanggal, harga, peserta, sisa kursi,
  uang masuk, belum lunas (per trip dan total keseluruhan).
- **Foto event/trip**: admin upload foto saat membuat/mengedit trip
  (JPG/PNG/WebP maks 5 MB), tampil di kartu trip dashboard, halaman
  manifest, dan Flutter (`photo_url` di API, upload multipart `photo`,
  ganti/hapus lewat edit trip, `PUT /api/trips/{id}`, atau
  `POST`/`DELETE /api/trips/{id}/photo`). Foto upload-an
  tersimpan di `public/images/trips/` dan tidak ikut ter-commit.
  Jenis file diverifikasi dari isi file (MIME server), ekstensi akhir
  mengikuti MIME itu dan nama file acak; folder upload melarang
  eksekusi script (`.htaccess`).
- **Kombinasi warna artistik**: dasar biru Vivid Azure/navy glass premium
  ditambah aurora multiwarna (cyan, violet, pink, coral, emas, teal)
  di web & Flutter, teks tetap terbaca.
- **Invoice per orang ala InvoiceTemple** (menu **Invoice** di web &
  Flutter): satu orang satu invoice — nama peserta, sudah bayar berapa,
  total, sisa, status Lunas/Belum Lunas/Overdue (lewat jatuh tempo H-5).
  Rumus sama InvoiceTemple: subtotal = qty (pax) × rate (harga/orang),
  total = subtotal, balance due/sisa = total − paid. Klik nama orangnya
  untuk lihat invoice format Barokah yang sama persis, kirim/tagih WA,
  catat pembayaran/lunasi dari daftar. Pengaturan kop/bank/terms/TTD
  jadi tombol kecil **⚙ Pengaturan** di halaman Invoice, bukan menu
  utama. Peserta refund tidak ikut.
  API: `GET /api/invoices?status=&trip_id=&q=` (field qty/rate/amount/
  subtotal/total/paid/balance_due).
- **Invoice Advance** (tombol **⚡ Advance** di halaman Invoice): buat
  invoice sendiri satu per satu ala InvoiceTemple, bebas untuk apa saja
  (open trip, sewa bus, gathering, study tour, event, jasa lain) —
  klien + kategori + item bebas multi-baris, discount/tax persen atau
  nominal, preview live lembar format Barokah, cetak/PDF, kirim WA,
  edit/hapus (soft-delete). Matematika: amount = qty × rate,
  subtotal = jumlah amount, discount dari subtotal, tax dari
  (subtotal − discount), total = subtotal − discount + tax,
  balance due = total − paid (server menghitung ulang, angka klien
  diabaikan). API: `GET/POST /api/manual-invoices`,
  `GET/PUT/DELETE /api/manual-invoices/{id}`.
- **Modul InvoiceTemple di Advance** (tab Invoices / Estimates /
  Purchase Orders / Inventory / Receipts, web + APK): **Estimates**
  penawaran open/closed, satu klik convert jadi invoice Advance;
  **Purchase Orders** ke vendor draft/sent/received, convert jadi
  purchase record dan stok inventory terhubung bertambah;
  **Inventory** item/SKU/satuan, stok masuk/keluar/penyesuaian,
  peringatan stok menipis; **Receipts** kwitansi pembayaran,
  terhubung ke invoice Advance langsung mengurangi sisa
  (hapus kwitansi membalikkan nominalnya). Matematika dokumen
  sama persis invoice, server menghitung ulang. Edit PO received
  menyesuaikan stok sebesar selisih item, mengubah status dari/ke
  received dan menghapus/memulihkan PO membalikkan/menambahkan
  stok; paid invoice selalu = paid manual + total kwitansi aktif
  (form lama tidak menimpa kwitansi baru). Semua modul ini bisa
  dipulihkan/dihapus permanen dari menu Sampah.
- **Preview invoice**: tombol **Preview Invoice** di manifest peserta
  membuka modal pratinjau invoice persis tampilannya sebelum kirim
  WA/cetak (muat ulang untuk data/custom terbaru); di Flutter sheet
  pratinjau yang sama. Desain cetak invoice tidak berubah.
- **Preview invoice LIVE saat edit**: di halaman **Pengaturan Invoice**
  form edit di kiri dan preview invoice contoh di kanan berubah langsung
  mengikuti editan (kop, alamat, kontak, bank, terms, penanda tangan,
  upload TTD) sebelum disimpan; form **Custom invoice ini** di halaman
  invoice peserta juga di samping lembar invoice yang berubah langsung
  (admin pembuat, profil/nama penanda tangan + gambar TTD). Di Flutter
  menu Pengaturan Invoice membuka halaman Edit Invoice dengan preview
  live yang sama.
- **Template trip siap pakai** (kuota kursi diisi manual sesuai bus):
  | Trip | Tanggal | Harga/orang |
  | --- | --- | --- |
  | Open Trip Dufan Ancol | 17 Januari 2027 | Rp345.000 |
  | Open Trip Dufan Ancol | 31 Januari 2027 | Rp345.000 |
  | Open Trip Bromo–Yogyakarta | 29–31 Januari 2027 | Rp1.555.000 |
- **Manifest peserta**: nama, nomor WhatsApp, jumlah orang, meeting point.
- **Status pembayaran otomatis**: Belum DP / Sudah DP / Lunas, dihitung
  dari riwayat pembayaran (DP, cicilan, pelunasan) — tidak pernah basi.
- **Catat pembayaran** + tombol **Bayar Lunas Sekaligus**.
- **Tagih via WA**: tautan `wa.me` (nomor dinormalisasi ke format 62)
  dengan teks tagihan siap kirim; setelah lunas berubah jadi
  **Kirim Bukti Lunas**.
- **Invoice & bukti DP otomatis**: setelah pembayaran tercatat, tombol
  **Kirim Invoice WA** mengirim teks rapi (no. invoice, trip, tanggal,
  jumlah orang, titik kumpul, total, sudah dibayar, sisa, status) lewat
  `wa.me`; tombol **Invoice** membuka halaman invoice siap cetak /
  simpan PDF dari browser. API Flutter: `GET /api/participants/{id}/invoice`.
- **Invoice bisa di-custom admin** (menu **Pengaturan Invoice**): nama
  perusahaan/brand, alamat (default Jl. Bhayangkara Gotong Royong,
  Gg. Kencana No. 30, Sukabumi), mobile, telephone, email, website,
  bank + nomor rekening + atas nama, terms, dan nama penanda tangan
  default — tersimpan dan dipakai semua invoice. Admin yang pertama
  menerbitkan invoice tercatat sebagai **Dibuat oleh** (tampil di invoice
  dan teks WA) dan bisa diganti per invoice di halaman invoice.
- **Profil penanda tangan** seperti aplikasi Invoice Template: upload
  gambar tanda tangan sendiri (PNG transparan, maks 2 MB) + nama, simpan
  sebagai profil (default: Syifa Indah), jadikan default, atau pilih
  profilnya per invoice. Upload TTD baru disimpan privat di
  `storage/app/private/signatures/` dan disajikan lewat URL bertanda
  tangan sementara (file lama/TTD bawaan tetap tampil). Nomor invoice
  diterbitkan lewat tombol **Terbitkan Invoice** (POST), bukan saat
  halaman dibuka. API: `GET/PUT /api/invoice-settings`,
  `GET/POST /api/invoice-signers`,
  `PUT /api/participants/{id}/invoice` (`invoice_issued_by`,
  `invoice_signer_id`, `invoice_signer_name`).
- **Denah duduk per trip** (tombol **Denah Duduk** di halaman trip),
  tampilan sama seperti contoh denah Barokah: judul DENAH DUDUK + nama
  trip, DASHBOARD, CO DRIVER | TL | DRIVER, grid kursi bernomor berwarna
  per rombongan, tabel NO | NAMA, fasilitas bus, latar dekorasi biru. Full custom: preset Bus Besar
  50 seat / Bus Medium 33 / Hiace 15 / Elf 19 / custom bebas 1–100 kursi
  (jumlah, kursi kiri–kanan lorong, baris belakang menyambung), nama +
  fasilitas bisa diganti. Judul trip di denah (baris oranye + hijau),
teks tanggal/kapan, dan daftar fasilitas bus juga teks bebas per denah
(kosong = otomatis nama/tanggal trip; fasilitas satu per baris,
tambah/hapus bebas) — tampil di cetak/PDF, link publik, dan teks WA.
Admin klik kursi lalu pilih
  peserta manifest atau isi nama manual, nomor tampil custom, warna
  rombongan (bisa diterapkan ke semua kursi peserta), tukar/pindah/
  kosongkan kursi, **Isi Otomatis dari Manifest**, cetak/simpan PDF,
  bagikan link publik read-only + teks WA. API Flutter:
  `GET/PUT /api/trips/{id}/seat-map`,
  `PUT/DELETE /api/trips/{id}/seat-map/seats/{no}`,
  `POST /api/trips/{id}/seat-map/swap`,
  `POST /api/trips/{id}/seat-map/auto-fill`.
- **Digital marketing** (menu **📣 Digital Marketing**), pilihan Zahran
  1/6/4/3 — tanpa log lead manual, tanpa link pendaftaran publik, tanpa
  buku panduan:
  1. **Pusat konten**: kalender konten sebulan (klik tanggal = tambah
     konten), ide/script/caption siap copas, status Draft/Terjadwal/
     Terposting, platform Instagram/TikTok/Facebook, format, link
     postingan, performa insight diisi manual (views, like, komentar,
     share, save, follower baru), progres **KPI konten bulan ini dari
     target 20–25**.
  6. **Pengingat posting**: jadwal hari ini + yang terlewat muncul di
     pusat konten dan dashboard utama, tombol **Tandai Terposting**.
  4. **Bank ide & hook**: ide konten, hook yang pernah jalan, audio
     trending, berkategori; tombol **Jadikan Konten** mengubahnya jadi
     item kalender (hook masuk script, audio masuk catatan).
  3. **Laporan bulanan otomatis** buat Pak Rizal: konten terposting vs
     KPI, views, engagement, follower baru (per konten, atau total
     bulanan manual yang menang atas jumlah per konten), konten terbaik,
     peserta + uang masuk dari sumber digital (Instagram/TikTok/Facebook)
     dari manifest; teks siap salin, **Cetak/Simpan PDF**, **Export CSV**.
- **Laporan per trip** yang bisa disalin atau dikirim via WhatsApp ke
  manajemen, plus **export CSV** manifest (siap dibuka di Excel).
- **Import peserta CSV saja** (file Excel disimpan sebagai CSV dulu): template kolom
  nama/whatsapp/jumlah/titik_kumpul/sumber_lead, preview + error per baris,
  anti duplikat nomor WA di trip yang sama, maksimal 1.000 baris per import.
  Export CSV dilindungi dari formula injection Excel.
- **Pilih kursi setelah deposit**: di manifest tiap peserta ada tombol
  **Pilih Kursi** — admin klik kursi kosong di denah untuk peserta itu
  (sejumlah orangnya, mis. Zahran DP lalu kursi nomor 5), bisa ganti/lepas,
  kursi peserta lain tidak bisa dipilih dobel, peserta belum DP diberi
  peringatan deposit dulu. Nomor kursi tampil di manifest, denah, dan
  teks invoice WA. API: `POST /api/participants/{id}/seats`.
- Header aplikasi menampilkan logo Barokah kecil di kiri atas (tanpa maskot, tanpa garis kotak); maskot hanya di halaman login tanpa logo di dekatnya, bergerak mengikuti kursor, dengan latar doodle travel parallax + bumi hologram wireframe cyan berputar. Login berhasil: animasi berangkat ke pantai/gunung. Login salah: animasi terkunci + sound meme lokal WebAudio (tanpa file berhak cipta)
  (web & Flutter).
- **Reminder belum lunas H-5**: daftar peserta belum lunas mendekati
  keberangkatan, tombol Tagih via WA berurutan.
- **Catatan peserta**: catatan bebas per peserta (permintaan khusus, alergi,
  janji pelunasan tanggal berapa, dll) nempel di data peserta, tampil di
  manifest, bisa tambah/edit/hapus, ada penanda **★ penting** (badge kuning
  di nama peserta, catatan penting tampil paling atas). API:
  `GET/POST /api/participants/{id}/notes`, `PUT/DELETE /api/notes/{id}`;
  catatan juga ikut di data peserta API (`notes`, `important_notes_count`).
- **Notifikasi admin**: lonceng + badge belum dibaca di header dan menu
  **Notifikasi** untuk peserta baru, pembayaran masuk, dan reminder H-5
  belum lunas (satu per peserta per hari, hitung mundur H-5 s.d. H-0).
  Klik notifikasi menandai sudah dibaca dan membuka tujuannya; ada tombol
  tandai semua sudah dibaca. Notifikasi browser muncul bila admin memberi
  izin dan tab aplikasi terbuka (badge diperbarui berkala). Batas jujur:
  push SOS ke HP saat aplikasi tertutup lewat FCM siap aktivasi
  (lihat Push SOS FCM di bawah); notifikasi admin lain belum push. API: `GET /api/notifications`,
  `POST /api/notifications/{id}/read`, `POST /api/notifications/read-all`.
- **Sumber lead per peserta** (Instagram/TikTok/Facebook/WhatsApp/Lainnya)
  + laporan peserta dan uang masuk per sumber.
- **Refund & reschedule tercatat**: status, nominal refund, pindah trip,
  riwayat per peserta; kursi dan laporan uang menyesuaikan.
- **Backup database**: otomatis harian (02.00, butuh cron
  `schedule:run`) + tombol backup manual dan download, retensi 12 terakhir.
  Format JSON konsisten untuk SQLite/MySQL, disertai checksum SHA-256
  (`.sha256`) dan metadata (`.meta.json`); mencakup tabel penting (tanpa
  password user dan tanpa token API) **plus foto trip dan tanda tangan**
  sebagai base64. Bila `APP_KEY` terisi, isi backup terenkripsi
  AES-256-GCM (`.json.enc`, kunci turunan `APP_KEY` — restore harus di
  aplikasi dengan `APP_KEY` yang sama); tanpa `APP_KEY` backup JSON polos
  dan metadata jujur `encrypted: false`. Restore terprogram:
  `php artisan backup:restore` (backup terbaru, minta konfirmasi) atau
  `php artisan backup:restore <path> --force`; password user yang sudah
  ada dipertahankan, user baru dari backup mendapat password acak.
  Ekspor dibaca dalam satu snapshot transaksi; restore memvalidasi
  referensi antar-tabel dan membersihkan tabel yang tidak ada di
  backup lama (termasuk tabel Temple) supaya tidak ada data yatim.
  Kegagalan backup ditampilkan ke admin dan dicatat ke log. Role tetap
  satu: Admin.
- **Aturan manifest**: kuota kursi ditegakkan (tambah/edit/import/
  reschedule; kuota 0 = belum diatur), pax 1–100, format WA Indonesia
  divalidasi, duplikat nama+WA sama di trip sama ditolak (WA sama beda
  nama untuk keluarga/rombongan boleh, peserta refund boleh daftar
  ulang), pembayaran tidak melebihi sisa dan tidak bertanggal masa
  depan, harga invoice di-snapshot saat terbit, refund membebaskan
  kursi dan tidak bisa dobel, reschedule membersihkan refund/kursi lama.
  GET API tidak menerbitkan invoice; terbit hanya lewat aksi eksplisit.
  API pembayaran/import/invoice Advance/modul Temple mendukung
  header `Idempotency-Key` (field body `idempotency_key` diterima
  sebagai cadangan); form web terkait memakai token anti-submit-dobel.
- **Scheduler** (butuh cron `schedule:run` di server): reminder H-5
  harian 07.00, backup harian 02.00, prune audit/notifikasi/idempotency
  Senin 03.00. Notifikasi per-admin; reminder dibersihkan setelah
  lunas/refund/reschedule/hapus.
- Tampilan mobile-first Bahasa Indonesia, warna brand Barokah
  (Vivid Azure `#00AAFF`, aksen kuning `#FFBC11`, font Poppins).

## Stack

Laravel 13 + SQLite (bawaan) atau MySQL, PHP 8.3+ (produksi Hostinger
PHP 8.4). Skema database, use case, status fitur, dan runbook deploy/
rollback Hostinger ada di folder `docs/` (`docs/deploy-hostinger.md`).
Tidak ada QR/check-in peserta, link pendaftaran publik, guidebook di
dalam Manifest, atau log lead manual (keputusan Zahran).

## Cara menjalankan (lokal)

```bash
git clone https://github.com/alejandrozahran-cyber/manifest-barokah.git
cd manifest-barokah
composer install
cp .env.example .env
php artisan key:generate
# Pulihkan logo/maskot asli (biner) dari base64 di repo:
python3 tool/restore_invoice_images.py
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Sebelum `migrate --seed` pertama, isi `ADMIN_SYIFA_PASSWORD` dan
`ADMIN_ZAHRAN_PASSWORD` di `.env` dengan password kuat pilihan
sendiri (berbeda dari username). **Tidak ada password bawaan** —
repo ini publik, jadi seeder fail-closed: env password kosong =
seeder berhenti dengan error dan tidak membuat akun apa pun.

Buka http://localhost:8000 lalu login dengan salah satu akun admin:
username `adminsyifa` (Teh Syifa, Admin) atau `adminzahran` (Zahran),
passwordnya sesuai yang diisi di `.env` tadi. Login memakai
username, bukan email.

Akun lapangan permanen — `OwnerBarokah` (Owner, tampil
"Owner Barokah"), `Risman`, `Asep`, `Sahrul` (Tour Leader),
dan tour leader lain — dibuat admin dari halaman **Pantau
Lapangan → Akun Permanen** (tanpa email, tidak ada kode
undangan, login case-insensitive); pemiliknya wajib
mengganti password pada login pertama. Akun lama
`pakrizal`/username kecil dikenali sebagai akun yang sama
(tidak dobel) dan bisa dirapikan username-nya dari Pantau.
Alternatif seeder: isi `PAKRIZAL_PASSWORD`/
`RISMAN_PASSWORD`/`ASEP_PASSWORD`/`SAHRUL_PASSWORD` di
`.env` server sebelum `db:seed` (kosong = dilewati).

**Laporan pengeluaran trip** dibuat tour leader sendiri
(web menu Laporan, aplikasi tab Laporan): kepala laporan
tanggal + trip apa (bebas ketik, saran trip existing),
lalu baris pengeluaran **tanpa kategori** — keterangan
bebas (mis. parkir bus, tol), nominal, foto bukti
**opsional** (badge halus "tanpa bukti"). Total dihitung
server; Admin/Owner melihat total per tanggal/trip/orang
+ rincian, marketing read-only, TL hanya miliknya. Ada
kalkulator glass gaya iPhone di form pengeluaran
("Pakai hasil" masuk ke nominal). Penugasan admin bukan
syarat laporan/sharelock/SOS.

Sharelock ala WhatsApp live location: tekan **Bagikan
Lokasi Langsung**, pilih durasi 15 menit / 1 jam / 8 jam /
Sampai saya matikan (maksimal 3 hari), bisa dikaitkan ke
laporan trip, lalu **Bagikan**. Selama aktif tampil sisa
waktu + **Berhenti Berbagi** + perpanjang/ubah durasi;
server menyimpan expiry per sesi (ping sesudah expiry
ditolak, status mati otomatis; SOS mengabaikan durasi).
Mulai berbagi mengirim notifikasi `sharelock_started`
sekali per sesi ke pemantau. Semua akun yang login bisa
melihat peta 2D ringan mirip Google Maps + status semua
orang di menu **Status Sharelock** dan **Pantau
Lapangan** (bilah cari, chip Semua/Nyala/Mati/SOS,
kontrol kanan layer/lokasi saya/zoom, bottom-sheet
daftar, popup orang + tombol WA; pin hanya nyala/basi,
mati tanpa koordinat; tamu tidak bisa). Peta MapLibre
tanpa API key: default jalan OpenStreetMap
(© OpenStreetMap contributors), satelit Esri 2D +
label pilihan (atribusi Esri, Maxar, Earthstar
Geographics), tanpa terrain/pitch/3D. Pin foto/inisial,
label nama, lingkaran akurasi GPS; akurasi >500 m
"GPS tidak akurat" (pin kuning, basi). Browser hanya
mengirim selama halaman sharelock terbuka.
Hemat baterai adaptif (mode Seimbang, bawaan): bergerak
kirim tiap ±8 detik, diam terdeteksi 2,5 menit turun
heartbeat 90 detik (pin tetap nyala, ambang basi server
5 menit), bergerak lagi langsung rapat; mode Akurat selalu
5 detik; SOS aktif pengirim mengabaikan hemat (5 detik).
Polling status terlihat 15 detik (SOS aktif 5 detik),
tab tersembunyi 120 detik; peta jeda render saat
tersembunyi; Wake Lock hanya saat sharelock nyala +
halaman terlihat. Indikator "Live akurat"/"Hemat baterai,
diam" tampil di toggle, daftar, dan popup (`client_mode`).
SOS darurat: banner merah berkedip di Status Sharelock + Pantau
yang tidak bisa ditutup penerima sampai SOS ditangani
Pak Rizal/Teh Syifa atau dibatalkan pengirim, dengan bunyi
alarm (sesudah pengguna berinteraksi dengan halaman, batas
autoplay browser) dan getar di HP. Tombol SOS web
tekan-tahan 2 detik anti salah tekan. Aplikasi polling
`GET /api/sos/active` sebagai jalur cadangan.

Push SOS FCM (server): SOS baru/menyala ulang mengirim push
FCM HTTP v1 data-only prioritas HIGH ke semua perangkat
dengan sesi API yang masih berlaku selain pengirim. SOS
ditangani/selesai mengirim `sos_resolved` ke **semua** perangkat
dengan sesi aktif, termasuk pengirim dan HP lain milik
Owner/Admin yang menanggapi. Setiap event berisi hanya
`type`, `sos_id`, `status`, `event_version` (semua string);
nama/username, lokasi dan detail perjalanan **tidak**
masuk FCM/layar kunci karena pesan yang sudah antre tidak
dapat ditarik setelah sesi dicabut. Lihat detail terbaru
di aplikasi melalui API yang terautentikasi. Android
`collapse_key` `sos-{id}`, TTL SOS 1 jam / resolved 10 menit.
Push `sharelock_started` dan `team_chat` juga generik.

`POST /api/device-token` mengikat instalasi ke sesi bearer
aktif (termasuk role saat mendaftar); `DELETE /api/device-token`
menghapus pendaftaran sesi itu. Pencabutan token API (logout,
ganti/reset password, cabut sesi atau pembatasan jumlah sesi)
juga menghapus pendaftaran FCM melalui foreign key; sesi
kedaluwarsa/role berubah/password wajib ganti tidak menerima
push sampai sesi sah dan perangkat mendaftar ulang. Token
yang sama di sesi login baru berpindah ke sesi itu, token
UNREGISTERED dihapus hanya bila masih pendaftaran yang sama.
**Pembaruan ini memerlukan migrasi database Manifest sebelum
kode baru aktif.** Pendaftaran lama tidak dapat disambungkan
ke sesi secara aman, sehingga setiap HP staf wajib membuka
ulang/login ulang aplikasi untuk mendaftar, lalu uji penerimaan
SOS dengan perangkat terkunci. Jangan andalkan push sebagai
satu-satunya jalur darurat sebelum uji ini berhasil.

Aktifkan di server: isi `FCM_PROJECT_ID` +
`FCM_CREDENTIALS_PATH` (path file JSON service account di
luar `public_html`, tidak pernah masuk repo) di `.env`
server lalu `php artisan migrate` untuk tabel
`device_tokens`. Tanpa kredensial itu push diam dan SOS
tetap jalan lewat polling/banner; kegagalan FCM tidak pernah
menggagalkan SOS (fail-soft, tercatat di log tanpa token).

Untuk MySQL: ubah `DB_CONNECTION=mysql` di `.env` dan isi
`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`,
lalu jalankan ulang `php artisan migrate --seed`.

## Keamanan (penting)

- **Tidak ada password bawaan di repo publik ini.** Password akun
  admin baru wajib diisi lewat `.env` server
  (`ADMIN_SYIFA_PASSWORD` / `ADMIN_ZAHRAN_PASSWORD`, kuat dan
  berbeda dari username) SEBELUM `db:seed` pertama. Env kosong
  atau sama dengan username = seeder berhenti dengan error jelas
  dan tidak membuat akun setengah jadi.
- Akun yang sudah ada tidak pernah ditimpa passwordnya oleh
  seeder, jadi `db:seed` ulang di server live aman dan tidak
  butuh env password lagi. Ganti password lewat menu
  **Ganti Password** di aplikasi.
- **Tanda tangan pribadi tidak ada di repo.** File tanda tangan
  default hanya diletakkan manual di server pada
  `resources/private/tanda-tangan-syifa.jpg` (masuk `.gitignore`,
  jangan pernah di-commit), atau diupload lewat menu profil
  penanda tangan invoice. Tool restore hanya memulihkan aset
  publik (logo/maskot).
- File `.env` **tidak pernah** di-commit (sudah masuk `.gitignore`).
- Data peserta asli (nama, nomor WA, pembayaran) hanya ada di database
  aplikasi yang sudah ter-deploy — tidak pernah di-commit ke repo.
  Aplikasi dimulai dalam keadaan kosong; template trip dibuat dari
  tombol "Pakai Template" di halaman daftar trip.
- Saat deploy: set `APP_ENV=production`, `APP_DEBUG=false`, dan
  `APP_URL` ke domain sebenarnya.
- `db:seed` ulang tidak menimpa password admin yang sudah diganti.
- Respons web/API membawa header keamanan (HSTS di HTTPS,
  `X-Frame-Options: SAMEORIGIN`, `nosniff`, Referrer/Permissions-Policy,
  CSP dasar anti-clickjacking). CORS API dibatasi ke
  `https://manifest.barokahevent.com` + localhost pengembangan
  (aplikasi Flutter native tidak butuh CORS).
- Link publik denah duduk berlaku 30 hari sejak dibuat/diperbarui;
  tombol **Link Baru** di editor denah mengganti token dan memperpanjang
  masa berlakunya. Halaman publiknya `noindex` dan tidak menampilkan
  nomor WhatsApp peserta.

## API untuk Flutter (Barokah Manifest)

API JSON untuk aplikasi HP Flutter, role tetap satu: **Admin**.
Login `POST /api/login` dengan `{"username": "adminsyifa", "password": "..."}` (field lama `email` juga diterima)
mengembalikan `{"token": "...", "token_type": "Bearer", "expires_at": "...",
"user": {"id", "name", "username", "email", "role": "Admin"}}`. Semua endpoint lain
wajib header `Authorization: Bearer <token>`; tanpa token/token salah/
kedaluwarsa → `401`. Login salah → `401`. Token acak, yang disimpan di DB
hanya hash SHA-256-nya (tabel `api_tokens`), berlaku 30 hari, dan
`POST /api/logout` menonaktifkan token yang sedang dipakai. Ini token
bearer buatan sendiri, bukan Laravel Sanctum — Sanctum tidak bisa
diinstall di lingkungan build saat API ini dibuat (packagist tidak
terjangkau); perilakunya setara untuk kebutuhan aplikasi ini.
Semua nominal uang integer rupiah. Respons daftar dibungkus `{"data": [...]}`;
endpoint parity web (hapus/refund/reschedule/pelunasan/invoice/backup/
laporan/audit log/ganti password) mengembalikan `{"data": ..., "message": "..."}`
dan aksi pentingnya tercatat di audit log atas nama admin yang login.

| Method & path | Keterangan |
| --- | --- |
| `POST /api/login` | Login admin → token Bearer (maks 10x/menit) |
| `GET /api/me` | Profil admin yang sedang login |
| `GET /api/sharelock/status` | Status sharelock semua orang (semua role valid; payload sama web: koordinat/akurasi/heading/speed/foto hanya nyala/basi, mati null; label Admin untuk Teh Syifa) |
| `POST /api/sharelock/location` | Kirim posisi sharelock sendiri (`latitude`, `longitude`, `accuracy` 0-10000, `heading` 0-360, `speed` 0-200 m/detik, `client_timestamp` ms epoch, `start`, `duration_minutes`, `report_id` opsional) |
| `POST /api/sharelock/stop` | Matikan sharelock sendiri |
| `POST /api/sharelock/extend` | Perpanjang/ubah durasi sesi (`duration_minutes` 15/60/480/4320, `extend_mode` set/add) |
| `GET/POST /api/tour-leader-reports` | Daftar/buat laporan pengeluaran mandiri (filter `date_from`/`date_to`/`q`; TL hanya miliknya, marketing read-only) |
| `GET/PUT/DELETE /api/tour-leader-reports/{id}` | Detail/ubah/hapus laporan (pemilik TL saja untuk ubah/hapus) |
| `POST/DELETE /api/tour-leader-reports/{id}/expenses[/{expenseId}]` | Tambah/hapus pengeluaran tanpa kategori (keterangan, nominal, foto bukti opsional) |
| `GET /api/sos/active` | SOS aktif semua pengirim (semua role valid; polling aplikasi, cadangan push FCM) |
| `POST /api/sos` | Kirim SOS global (`latitude`, `longitude`, `accuracy`, `message`); satu SOS aktif per pengirim, kirim lagi memperbarui/menyala ulang; push FCM ke perangkat selain pengirim bila kredensial server terisi |
| `POST /api/sos/{id}/ack` | Tandai SOS ditangani (hanya Owner/Admin); push FCM `sos_resolved` |
| `POST /api/sos/{id}/cancel` | Batalkan/selesaikan SOS (pengirim sendiri atau Owner/Admin); push FCM `sos_resolved` |
| `POST /api/device-token` | Daftar/perbarui token FCM perangkat sendiri (`token`, `platform?`, `app_version?`); token berganti akun pindah pemilik |
| `DELETE /api/device-token` | Hapus token FCM perangkat sendiri (`token`, saat logout) |
| `POST /api/logout` | Revoke token saat ini |
| `POST /api/change-password` | Ganti password sendiri (`current_password`, `password`, `password_confirmation`); semua token API dicabut, login ulang |
| `GET /api/audit-log` | Audit log admin terbaru dulu (opsional `?page=`, `?per_page=` 1-100, `?action=`) |
| `GET /api/trips` | Daftar trip + sisa kursi, uang masuk, belum lunas |
| `POST /api/trips` | Buat trip (`name`, `departure_date`, `price_per_person`, `seat_quota`, `meeting_points`, `notes`) |
| `PUT /api/trips/{id}` | Edit trip (+ ganti/hapus foto: multipart `photo` / `remove_photo`) |
| `DELETE /api/trips/{id}` | Hapus trip ke Sampah (soft-delete, tercatat di audit log) |
| `GET /api/trash` | Daftar Sampah (trip, peserta, invoice Advance, estimate, purchase order, inventory, kwitansi terhapus) + pagination per jenis |
| `POST /api/trash/trips/{id}/restore` | Pulihkan trip dari Sampah |
| `DELETE /api/trash/trips/{id}` | Hapus permanen trip dari Sampah |
| `POST /api/trash/participants/{id}/restore` | Pulihkan peserta dari Sampah |
| `DELETE /api/trash/participants/{id}` | Hapus permanen peserta dari Sampah |
| `POST /api/trash/manual-invoices/{id}/restore`, `DELETE /api/trash/manual-invoices/{id}` | Pulihkan / hapus permanen invoice Advance (hapus permanen ditolak bila kwitansi aktif masih ada) |
| `POST /api/trash/estimates/{id}/restore`, `DELETE /api/trash/estimates/{id}` | Pulihkan / hapus permanen estimate |
| `POST /api/trash/purchase-orders/{id}/restore`, `DELETE /api/trash/purchase-orders/{id}` | Pulihkan (stok PO received ditambah lagi) / hapus permanen purchase order |
| `POST /api/trash/inventory-items/{id}/restore`, `DELETE /api/trash/inventory-items/{id}` | Pulihkan / hapus permanen item inventory |
| `POST /api/trash/receipts/{id}/restore`, `DELETE /api/trash/receipts/{id}` | Pulihkan (nominal masuk paid invoice lagi) / hapus permanen kwitansi |
| `GET /api/tokens` | Daftar token API aktif milik sendiri |
| `DELETE /api/tokens/{id}` | Cabut satu token API milik sendiri |
| `POST /api/tokens/revoke-others` | Cabut semua token lain (sesi ini tetap) |
| `GET /api/trips/{id}/report` | Laporan lengkap trip: ringkasan peserta/pax/uang masuk/refund/sisa, `status_counts`, per sumber lead, rincian peserta, `report_text` siap kirim WA |
| `GET /api/trips/{id}/manifest.csv` | Export CSV manifest (kolom sama export web) |
| `GET /api/trips/{id}/manifest.json` | Export manifest JSON (isi sama laporan lengkap) |
| `GET /api/trips/{id}/import/template` | Template CSV import peserta (sama web) |
| `GET /api/trips/{id}/participants` | Manifest peserta trip + status DP/Lunas, sisa, riwayat pembayaran |
| `POST /api/trips/{id}/participants` | Tambah peserta (`name`, `whatsapp`, `pax`, `meeting_point`, `lead_source`) |
| `POST /api/participants/{id}/payments` | Catat pembayaran (`amount`, `paid_at` opsional, `method`, `note`) → pembayaran + peserta terbaru |
| `PUT /api/participants/{id}` | Edit peserta (`name`, `whatsapp`, `pax`, `meeting_point`, `lead_source`) |
| `DELETE /api/participants/{id}` | Hapus peserta ke Sampah (soft-delete, kursi dibebaskan, tercatat di audit log) |
| `POST /api/participants/{id}/refund` | Refund (`refund_amount`, `refund_note` opsional) → status Refund + riwayat |
| `POST /api/participants/{id}/reschedule` | Pindah trip (`to_trip_id`, `note` opsional) → status aktif + riwayat |
| `POST /api/participants/{id}/pay-off` | Lunasi sisa sekaligus (`method`, `paid_at`, `note`, `idempotency_key` opsional); sudah lunas → `already_paid_off: true` tanpa pembayaran baru |
| `DELETE /api/payments/{id}` | Hapus satu catatan pembayaran → pembayaran terhapus + peserta terbaru |
| `POST /api/participants/{id}/invoice/issue` | Terbitkan nomor invoice (idempotent, `already_issued` bila sudah ada) |
| `GET /api/invoices` | Dashboard Invoice: ringkasan lunas/belum lunas/overdue + daftar invoice terpaginasi server (filter `status`/`trip_id`/`q`, `page`/`per_page` atau `limit`/`offset`, respons membawa `total`) |
| `GET /api/manual-invoices` | Invoice Advance: `{data:{summary,invoices,pagination},meta}`, filter `q`/`status` (lunas/belum/overdue)/`category`, `page`/`per_page` 1-100 (bawaan 50) |
| `POST /api/manual-invoices` | Buat invoice Advance bebas (klien, kategori, item qty×rate, discount/tax persen atau nominal, paid; total Rp0 ditolak) → 201, dukung `Idempotency-Key` |
| `GET/PUT/DELETE /api/manual-invoices/{id}` | Lihat / edit (partial, `expected_paid` anti form lama) / hapus soft-delete invoice Advance |
| `GET/POST /api/estimates`, `GET/PUT/DELETE /api/estimates/{id}`, `POST /api/estimates/{id}/convert` | Estimates open/closed + penanda tangan; daftar terpaginasi; convert jadi invoice Advance (idempoten, signer ikut) |
| `GET/POST /api/purchase-orders`, `GET/PUT/DELETE /api/purchase-orders/{id}`, `POST /api/purchase-orders/{id}/convert` | Purchase Orders draft/sent/received; daftar terpaginasi; convert/edit/hapus/restore menjaga stok inventory tetap benar |
| `GET/POST /api/inventory-items`, `PUT/DELETE /api/inventory-items/{id}`, `POST /api/inventory-items/{id}/movements` | Inventory + stok masuk/keluar/adjust, `low_stock`; daftar terpaginasi, riwayat mutasi per item maks 50 |
| `GET/POST /api/receipts`, `GET/DELETE /api/receipts/{id}` | Kwitansi pembayaran; daftar terpaginasi; terhubung invoice mengurangi sisa, hapus membalikkan |
| `GET/PUT /api/invoice-settings` | Pengaturan invoice (kop, bank, terms, penanda tangan) |
| `GET/POST /api/invoice-signers` | Profil penanda tangan invoice (nama + gambar TTD) |
| `PUT /api/invoice-signers/{id}` | Edit profil penanda tangan (upload TTD: multipart POST + `_method=PUT`; `remove_signature: true` menghapus gambar TTD) |
| `DELETE /api/invoice-signers/{id}` | Hapus profil penanda tangan |
| `POST /api/invoice-signers/{id}/default` | Jadikan penanda tangan default invoice baru |
| `GET /api/reminders` | Peserta belum lunas H-5 s.d. H-0 + `billing_link` WA |
| `GET/POST /api/participants/{id}/notes` | Catatan peserta (`body`, `is_important`) |
| `PUT/DELETE /api/notes/{id}` | Edit/hapus catatan peserta |
| `GET /api/notifications` | Notifikasi admin + `unread_count` (reminder H-5 ter-sync saat dibuka) |
| `POST /api/notifications/{id}/read` | Tandai satu notifikasi sudah dibaca |
| `POST /api/notifications/read-all` | Tandai semua notifikasi sudah dibaca |
| `GET /api/reports/lead-sources` | Peserta/pax/uang masuk per sumber lead (opsional `?trip_id=`) |
| `POST /api/import` | Import peserta: multipart `trip_id` + file CSV (kolom template web), atau JSON `{"trip_id", "rows": [...]}`; duplikat WA dilewati & dilaporkan |
| `POST /api/backup` | Buat backup database di server, respons metadata file |
| `GET /api/backups` | Daftar backup di server + `download_url` |
| `POST /api/backups` | Alias `POST /api/backup` |
| `GET /api/backups/{name}/download` | Unduh file backup (checksum diverifikasi; tidak cocok → `422`) |
| `GET /api/marketing/dashboard` | KPI konten bulan ini + pengingat hari ini/terlewat + jumlah bank ide baru |
| `GET /api/marketing/contents?month=YYYY-MM` | Kalender konten sebulan (filter `platform`, `status`) + KPI |
| `POST/PUT/DELETE /api/marketing/contents[/{id}]` | CRUD konten (judul, platform, format, ide/script/caption, status, jadwal, link, performa insight) |
| `POST /api/marketing/contents/{id}/mark-posted` | Tandai terposting (body opsional `post_url`) |
| `GET/POST/PUT/DELETE /api/marketing/ideas[/{id}]` | Bank ide/hook/audio (filter `type`, `category`, `status`) |
| `POST /api/marketing/ideas/{id}/convert` | Jadikan item kalender konten (`platform`, `scheduled_at` opsional) |
| `GET /api/marketing/report?month=YYYY-MM` | Laporan bulanan + teks siap kirim |
| `PUT /api/marketing/monthly-stat` | Follower bulanan manual (`month`, `new_followers`, `total_followers`, `notes`) |
| `POST`/`DELETE /api/trips/{id}/photo` | Upload/ganti (multipart `photo`) / hapus foto trip |
| `PUT /api/participants/{id}/invoice/custom` | Custom invoice per peserta (`description`, `due_date`, `terms`, `note`); tidak menerbitkan invoice |
| `GET /api/trips/{id}/seat-map/share-link` | Link publik denah (`url`/`share_url`, kedaluwarsa, teks WA) |
| `GET /api/reports/refund-reschedule` | Riwayat refund & reschedule terbaru (`?limit=`) |
| `POST /api/marketing/followers` | Catat total follower per platform (`platform`, `followers`, `recorded_at`) |

Syarat aplikasi HP nyambung beneran: server ini ter-deploy dengan HTTPS
di `manifest.barokahevent.com` — alamat itu terkunci di aplikasi Flutter
(host lain ditolak demi keamanan token), tidak ada menu ganti server.

## Tes

```bash
python3 tool/restore_invoice_images.py   # sekali setelah clone
php artisan test
```

Mencakup alur Belum DP → Sudah DP → Lunas, sisa kursi, uang masuk,
tautan tagih WA, laporan, export CSV, import CSV anti duplikat,
reminder H-5, sumber lead, refund/reschedule, backup,
dan API Flutter (login/token, trips, peserta, pembayaran,
reminder, laporan sumber lead, import, backup, parity web: hapus
trip/peserta/pembayaran, refund/reschedule/pelunasan, terbitkan
invoice, profil penanda tangan, backup list/download + checksum,
laporan trip + export manifest CSV/JSON, template import, audit log,
ganti password + daftar/cabut token, Sampah soft-delete, idempotency, digital marketing: pusat
konten/KPI, pengingat posting, bank ide jadi konten, laporan bulanan +
CSV, API marketing) di database testing
terpisah — database utama tetap kosong dari data contoh.
- Logo/maskot asli (biner) dipulihkan sekali setelah clone, sebelum
  menjalankan aplikasi/tes: `python3 tool/restore_invoice_images.py`
  (snapshot repo hanya menerima teks, jadi aset publik disimpan
  base64 di tool itu; hasil restore-nya masuk `.gitignore`).
  Tanda tangan pribadi sengaja tidak ikut: letakkan manual hanya
  di server pada `resources/private/tanda-tangan-syifa.jpg` atau
  upload lewat menu profil penanda tangan invoice.
