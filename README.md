# Barokah Manifest

Aplikasi internal **Barokah Tour Indonesia** untuk mencatat peserta open trip:
manifest per keberangkatan, status DP/pelunasan otomatis, sisa kursi,
tagihan WhatsApp, laporan untuk manajemen, dan export CSV.

Dibuat sebagai versi sendiri dari kebutuhan yang sama dengan aplikasi
manifest peserta komersial — data peserta milik Barokah, tidak tergantung
vendor, dan fitur bisa disesuaikan dengan cara kerja admin.

## Fitur

- **Login admin** — tidak ada halaman publik; data peserta hanya tampil setelah login.
- **Daftar trip** per keberangkatan: tanggal, harga, peserta, sisa kursi,
  uang masuk, belum lunas (per trip dan total keseluruhan).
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
  profilnya per invoice. API: `GET/PUT /api/invoice-settings`,
  `GET/POST /api/invoice-signers`,
  `PUT /api/participants/{id}/invoice` (`invoice_issued_by`,
  `invoice_signer_id`, `invoice_signer_name`).
- **Denah duduk per trip** (tombol **Denah Duduk** di halaman trip),
  tampilan sama seperti contoh denah Barokah: judul DENAH DUDUK + nama
  trip, DASHBOARD, CO DRIVER | TL | DRIVER, grid kursi bernomor berwarna
  per rombongan, tabel NO | NAMA, fasilitas bus, latar dekorasi biru. Full custom: preset Bus Besar
  50 seat / Bus Medium 33 / Hiace 15 / Elf 19 / custom bebas 1–100 kursi
  (jumlah, kursi kiri–kanan lorong, baris belakang menyambung), nama +
  fasilitas bisa diganti. Admin klik kursi lalu pilih
  peserta manifest atau isi nama manual, nomor tampil custom, warna
  rombongan (bisa diterapkan ke semua kursi peserta), tukar/pindah/
  kosongkan kursi, **Isi Otomatis dari Manifest**, cetak/simpan PDF,
  bagikan link publik read-only + teks WA. API Flutter:
  `GET/PUT /api/trips/{id}/seat-map`,
  `PUT/DELETE /api/trips/{id}/seat-map/seats/{no}`,
  `POST /api/trips/{id}/seat-map/swap`,
  `POST /api/trips/{id}/seat-map/auto-fill`.
- **Laporan per trip** yang bisa disalin atau dikirim via WhatsApp ke
  manajemen, plus **export CSV** manifest (siap dibuka di Excel).
- **Import peserta CSV/Excel** (simpan Excel sebagai CSV): template kolom
  nama/whatsapp/jumlah/titik_kumpul/sumber_lead, preview + error per baris,
  anti duplikat nomor WA di trip yang sama.
- **Reminder belum lunas H-7 & H-3**: daftar peserta belum lunas mendekati
  keberangkatan, tombol Tagih via WA berurutan.
- **Sumber lead per peserta** (Instagram/TikTok/Facebook/WhatsApp/Lainnya)
  + laporan peserta dan uang masuk per sumber.
- **Check-in hari H**: tandai peserta sudah naik bus, hitungan belum datang.
- **Refund & reschedule tercatat**: status, nominal refund, pindah trip,
  riwayat per peserta; kursi dan laporan uang menyesuaikan.
- **Backup database**: otomatis mingguan (Senin 02.00, butuh cron
  `schedule:run`) + tombol backup manual dan download. Role tetap satu: Admin.
- Tampilan mobile-first Bahasa Indonesia, warna brand Barokah
  (Vivid Azure `#00AAFF`, aksen kuning `#FFBC11`, font Poppins).

## Stack

Laravel 13 + SQLite (bawaan) atau MySQL, PHP 8.3+.
Skema database dan rencana fitur ada di folder `docs/`.

## Cara menjalankan (lokal)

```bash
git clone https://github.com/alejandrozahran-cyber/manifest-barokah.git
cd manifest-barokah
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Buka http://localhost:8000 lalu login dengan email/password admin
dari `.env` (`ADMIN_EMAIL` / `ADMIN_PASSWORD`).

Untuk MySQL: ubah `DB_CONNECTION=mysql` di `.env` dan isi
`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`,
lalu jalankan ulang `php artisan migrate --seed`.

## Keamanan (penting)

- **Ganti `ADMIN_PASSWORD` di `.env` SEBELUM menjalankan `db:seed`**
  di server asli. Password contoh di `.env.example` hanya placeholder.
- Sudah terlanjur seed dengan password contoh? Ganti lewat tinker:
  `php artisan tinker` lalu
  `App\Models\User::first()->update(['password' => Hash::make('password-baru')]);`
- File `.env` **tidak pernah** di-commit (sudah masuk `.gitignore`).
- Data peserta asli (nama, nomor WA, pembayaran) hanya ada di database
  aplikasi yang sudah ter-deploy — tidak pernah di-commit ke repo.
  Aplikasi dimulai dalam keadaan kosong; template trip dibuat dari
  tombol "Pakai Template" di halaman daftar trip.
- Saat deploy: set `APP_ENV=production`, `APP_DEBUG=false`, dan
  `APP_URL` ke domain sebenarnya.

## API untuk Flutter (Barokah Manifest)

API JSON untuk aplikasi HP Flutter, role tetap satu: **Admin**.
Login `POST /api/login` dengan `{"email": "...", "password": "..."}`
mengembalikan `{"token": "...", "token_type": "Bearer", "expires_at": "...",
"user": {"id", "name", "email", "role": "Admin"}}`. Semua endpoint lain
wajib header `Authorization: Bearer <token>`; tanpa token/token salah/
kedaluwarsa → `401`. Login salah → `401`. Token acak, yang disimpan di DB
hanya hash SHA-256-nya (tabel `api_tokens`), berlaku 30 hari, dan
`POST /api/logout` menonaktifkan token yang sedang dipakai. Ini token
bearer buatan sendiri, bukan Laravel Sanctum — Sanctum tidak bisa
diinstall di lingkungan build saat API ini dibuat (packagist tidak
terjangkau); perilakunya setara untuk kebutuhan aplikasi ini.
Semua nominal uang integer rupiah. Respons daftar dibungkus `{"data": [...]}`.

| Method & path | Keterangan |
| --- | --- |
| `POST /api/login` | Login admin → token Bearer (maks 10x/menit) |
| `GET /api/me` | Profil admin yang sedang login |
| `POST /api/logout` | Revoke token saat ini |
| `GET /api/trips` | Daftar trip + sisa kursi, uang masuk, belum lunas |
| `POST /api/trips` | Buat trip (`name`, `departure_date`, `price_per_person`, `seat_quota`, `meeting_points`, `notes`) |
| `GET /api/trips/{id}/participants` | Manifest peserta trip + status DP/Lunas, sisa, riwayat pembayaran |
| `POST /api/trips/{id}/participants` | Tambah peserta (`name`, `whatsapp`, `pax`, `meeting_point`, `lead_source`) |
| `POST /api/participants/{id}/payments` | Catat pembayaran (`amount`, `paid_at` opsional, `method`, `note`) → pembayaran + peserta terbaru |
| `POST /api/participants/{id}/check-in` | Check-in hari H; body opsional `{"checked_in": true/false}`, tanpa body = toggle |
| `GET /api/reminders` | Peserta belum lunas H-7/H-3 + `billing_link` WA |
| `GET /api/reports/lead-sources` | Peserta/pax/uang masuk per sumber lead (opsional `?trip_id=`) |
| `POST /api/import` | Import peserta: multipart `trip_id` + file CSV (kolom template web), atau JSON `{"trip_id", "rows": [...]}`; duplikat WA dilewati & dilaporkan |
| `POST /api/backup` | Buat backup database di server, respons metadata file |

Syarat aplikasi HP nyambung beneran: server ini ter-deploy dengan HTTPS,
lalu URL-nya diisi di menu Pengaturan API Server pada aplikasi Flutter.

## Tes

```bash
php artisan test
```

Mencakup alur Belum DP → Sudah DP → Lunas, sisa kursi, uang masuk,
tautan tagih WA, laporan, export CSV, import CSV anti duplikat,
reminder H-7/H-3, sumber lead, check-in, refund/reschedule, backup,
dan API Flutter (login/token, trips, peserta, pembayaran, check-in,
reminder, laporan sumber lead, import, backup) di database testing
terpisah — database utama tetap kosong dari data contoh.
- Gambar logo & tanda tangan default invoice dipulihkan setelah clone:
  `python3 tool/restore_invoice_images.py` (snapshot push hanya menerima teks).
