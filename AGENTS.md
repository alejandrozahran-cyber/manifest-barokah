# Panduan Agen — Barokah Manifest

Aplikasi internal Barokah Tour Indonesia: Laravel 13 (PHP 8.3+,
produksi 8.4) + Flutter, database SQLite/MySQL. Web admin +
API JSON untuk aplikasi Flutter. Baca `README.md` untuk fitur,
API, dan cara menjalankan; `docs/` untuk runbook deploy.

## Aturan yang tidak boleh dilanggar

- **Repo ini publik.** Jangan pernah commit: password/secret/API
  key, file `.env` (selain `.env.example` tanpa nilai rahasia),
  tanda tangan pribadi (`resources/private/`), keystore Android,
  data peserta asli (nama, nomor WA, pembayaran), atau backup
  database. Secret hanya di `.env` server / GitHub Actions secrets.
- **Tidak ada password bawaan.** Seeder fail-closed: akun admin
  baru hanya dibuat bila `ADMIN_SYIFA_PASSWORD` /
  `ADMIN_ZAHRAN_PASSWORD` terisi di `.env` (kuat, beda dari
  username). Akun permanen lapangan dibuat dari form Pantau
  (password awal diinput admin) atau seeder opsional dari
  `PAKRIZAL_PASSWORD`/`RISMAN_PASSWORD`/`ASEP_PASSWORD`/
  `SAHRUL_PASSWORD` di `.env` server, wajib ganti pada login
  pertama. Jangan tambahkan fallback password di kode, tes,
  atau dokumentasi. Akun yang sudah ada tidak ditimpa seeder.
- **Data open trip asli tidak boleh dihapus.** Data contoh/dummy
  hanya yang jelas ditandai uji (mis. AUDIT-TEST) dan itu pun
  hanya dengan persetujuan pemilik.
- **Jangan sentuh situs guidebook** (`barokahevent.com`) dari
  repo ini; Manifest berdiri sendiri di
  `manifest.barokahevent.com`.
- Keputusan produk pemilik: tidak ada QR/check-in peserta,
  pendaftaran publik, guidebook di dalam Manifest, atau log lead
  manual. Jangan usulkan ulang tanpa diminta.
- Harga/fasilitas/jadwal paket tidak boleh dikarang: hanya dari
  database Harga Vendor yang terverifikasi; harga basi/belum ada
  memblokir export. Pesan error ke pengguna harus ramah dan tidak
  membocorkan nama variabel env/detail server.

## Cara kerja di repo ini

- Empat role: Admin (adminsyifa/Teh Syifa; role internal
  `operasional`, label tampil selalu "Admin"), `marketing`
  (adminzahran, Digital Marketing + ikut memantau Pantau
  Lapangan/SOS, tanpa mengelola lapangan), `tour_leader`
  (laporan pengeluaran MANDIRI: kepala tanggal + trip apa,
  baris keterangan bebas + nominal + foto bukti OPSIONAL,
  TANPA kategori dan tanpa penugasan admin; sharelock ala
  WhatsApp pilih durasi 15 menit/1 jam/8 jam/Sampai saya
  matikan maks 3 hari, expiry server per sesi, SOS), dan
  `owner` (OwnerBarokah, pantau semua read-only di luar
  halaman Pantau). Akun permanen persis: `OwnerBarokah`
  (owner, tampil "Owner Barokah"), `Risman`, `Asep`,
  `Sahrul` (tour leader) + TL lain; login username+password
  tanpa email, case-insensitive, dibuat admin dari Pantau
  (password awal resmi pemilik hanya untuk 4 akun itu,
  wajib diganti login pertama; akun lama pakrizal/risman
  kecil tidak dobel, dirapikan dari Pantau); tidak ada
  pendaftaran publik/kode undangan. Semua akun yang login
  bisa melihat peta 2D ringan mirip Google Maps + status
  sharelock semua orang (bilah cari, chip
  Semua/Nyala/Mati/SOS, kontrol kanan, bottom-sheet,
  popup orang + WA) di Status Sharelock dan Pantau
  (MapLibre tanpa API key: default jalan OpenStreetMap,
  satelit Esri 2D pilihan, TANPA terrain/pitch/3D;
  atribusi tampil; pin foto/inisial + akurasi GPS;
  koordinat hanya nyala/basi, mati null); tamu tidak
  bisa. Notifikasi `sharelock_started` sekali per sesi
  mulai (in-app + FCM). API: sharelock status/location/
  stop/extend, laporan `/api/tour-leader-reports` CRUD +
  expenses (semua role valid, token; TL hanya miliknya,
  marketing read-only). Kalkulator glass di form
  pengeluaran web + Flutter (logika murni tanpa eval).
  SOS darurat menyala terus untuk semua akun login
  (banner berkedip+bunyi sesudah interaksi+getar, tanpa
  tombol tutup) sampai ditangani owner/Admin atau
  dibatalkan pengirim; API `GET /api/sos/active`,
  `POST /api/sos` (anti duplikat per pengirim),
  `POST /api/sos/{id}/ack` (owner/Admin),
  `POST /api/sos/{id}/cancel` (pengirim/owner/Admin).
  FCM SOS siap aktivasi (device_tokens, /api/device-token,
  FcmService HTTP v1 fail-soft, Flutter firebase_messaging +
  service native alarm saat aplikasi tertutup); aktif sesudah
  Zahran menaruh google-services.json + service account di
  luar public_html dan mengisi FCM_PROJECT_ID/
  FCM_CREDENTIALS_PATH di .env server (jangan karang key,
  jangan commit file itu). APNs/iOS belum.
  Hemat baterai adaptif web: Seimbang bergerak 8 detik,
  diam 2,5 menit heartbeat 90 detik (ambang basi 5 menit
  jadi tetap nyala), Akurat/SOS 5 detik; polling terlihat
  15 detik (SOS 5), tersembunyi 120 detik; mode tampil
  via client_mode live/hemat. Tanpa klaim persen baterai.
  Ditegakkan middleware web + API,
  bukan cuma menu — perubahan akses wajib tes role.
- Nominal uang integer rupiah; total invoice/paket dihitung
  ulang di server, jangan percaya angka dari klien/AI.
- Setelah clone: `python3 tool/restore_invoice_images.py` untuk
  logo/maskot asli (biner, sumber base64 di tool itu; hasilnya
  di-`.gitignore`). Tanda tangan tidak ikut — file server saja.
- Tes: `php artisan test` (database testing terpisah). Tambahkan
  tes regresi untuk setiap perbaikan bug/keamanan; jangan
  melemahkan assert yang bermakna supaya tes hijau.
- CI: `.github/workflows/test-laravel.yml` satu-satunya job tes
  Laravel; `build-apk.yml` hanya build APK Flutter. Jangan
  duplikasi job. Pin action ke SHA hanya bila SHA terverifikasi
  dari rilis resminya — jangan mengarang SHA.
- Backup sebelum deploy; jangan deploy/push tanpa persetujuan
  pemilik. Perubahan skema lewat migration, bukan edit manual DB.
- Bahasa UI/dokumentasi: Bahasa Indonesia. Warna brand Vivid
  Azure `#00AAFF`, aksen kuning `#FFBC11`, font Poppins; logo
  asli jangan digambar ulang.
