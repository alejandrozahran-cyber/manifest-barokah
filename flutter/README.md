# Barokah Manifest — Flutter

Aplikasi HP Barokah Manifest (Admin saja, Bahasa Indonesia), versi
**1.1.0+2**. Desain terang premium: latar putih/abu sangat muda, kartu
putih, aksen Vivid Azure #00AAFF secukupnya + kuning #FFBC11 (chip,
banner, dan overlay login memakai azure muda, tidak biru kuat), ringan
untuk HP RAM 4GB (list lazy `ListView.builder`, decode foto dibatasi
`cacheWidth`, reload parsial, tanpa blur berat).

QR Code & check-in **ditunda/dihapus** (keputusan Zahran): tidak ada
kode QR/check-in di aplikasi ini.

## Layar & fitur
- Login admin + auto-login offline-first (cache terenkripsi langsung
  dibuka, validasi `/api/me` di latar belakang).
- Dashboard lazy, Daftar Trip: buat/edit/hapus, **upload/ganti/hapus
  foto trip**, **duplikat/template trip** (salin dari trip tersimpan,
  tanggal baru dipilih admin), tujuan trip.
- Manifest Peserta: **cari nama/WA/trip + filter trip + nama trip di
  kartu**, filter status, Tagih WA (nomor dinormalisasi ke 62),
  **catat pembayaran dengan metode/tanggal/catatan**, pelunasan
  (metode/tanggal/catatan), catatan peserta, pilih kursi (denah membawa
  trip asli peserta), preview invoice, **custom invoice per peserta**,
  **cetak/bagikan PDF invoice** (PDF dibuat lokal), kirim invoice WA,
  riwayat pembayaran, terbitkan invoice, refund/reschedule + riwayatnya.
- Denah Duduk dari kartu trip, manifest, atau Lainnya (pilih trip asli,
  kursi terisi terlihat): preset/custom 1–100, edit label
  DASHBOARD/CO DRIVER/TL/DRIVER, judul & fasilitas **hanya dari server**
  (tidak dikarang), tukar kursi, isi otomatis, **kosongkan semua
  kursi**, bagikan WA, **bagikan link denah** (dari `share_url` server;
  bila server belum menyediakan, teks denah dibagikan dan dikatakan
  jujur — URL tidak dikarang).
- Dashboard Invoice berpaginasi `limit/offset` (50/halaman, tombol Muat
  Lebih Banyak, label "menampilkan X dari Y sesuai filter"; ringkasan
  diberi label mengikuti filter).
- Digital Marketing lengkap: konten **tambah/edit/hapus**, platform/
  format/status/**jadwal tanggal+jam**/**caption** (lihat & salin),
  **insight** (views/engagement/likes/komentar/share/save/follower
  baru), bank ide tambah/edit/hapus/jadikan konten, laporan + export
  CSV/PDF, **catat total follower** manual (tidak dikarang), target KPI
  dari laporan server bila tersedia.
- Notifikasi: ketuk membuka tujuan (manifest/invoice/reminder/denah)
  sekaligus menandai dibaca.
- Lainnya: Laporan (+export CSV/PDF), Import Peserta (**preview baris
  + status duplikat/invalid sebelum import, pilih file CSV dari HP**,
  tempel CSV, baris contoh template tidak ikut terimport, sumber lead
  tidak peka huruf), Refund & Reschedule + riwayat, Backup,
  Penanda Tangan Invoice (upload PNG **byte asli tanpa kompresi ulang
  agar transparansi terjaga**, opsi **hapus gambar TTD**), Audit Log
  berpaginasi, **Log Error Aplikasi** (crash reporting lokal, tanpa
  layanan eksternal), Ganti Password (setelah sukses diarahkan login
  ulang dengan jelas).

## Keandalan mutasi
- Guard double-tap semua aksi mutasi (kunci per aksi).
- Simpan sukses tapi reload gagal **tidak** dilaporkan gagal simpan;
  pesan membedakan dan melarang mengulang agar tidak dobel.
- Idempotency key (header `Idempotency-Key` + field `idempotency_key`)
  pada pembayaran, pelunasan, dan import; key sama dipakai ulang untuk
  retry isi yang sama.
- Reload parsial per bagian (peserta/notifikasi/reminder/marketing/
  pengaturan invoice), bukan muat ulang penuh setiap simpan.

## Data, cache & API
Server DIKUNCI ke https://manifest.barokahevent.com. Token Bearer di
secure storage (Android Keystore). Snapshot cache offline
**terenkripsi** di `flutter_secure_storage` + gzip (bukan
SharedPreferences plaintext; cache plaintext lama dimigrasikan sekali
lalu dihapus), tanpa token/password, dan bisa dibuka offline tanpa
validasi online dulu.

Endpoint yang dulu diasumsikan aplikasi kini **sudah nyata di backend
Laravel** (rekonsiliasi 17 Desember 2026, dites di
`tests/Feature/ApiReconciliationTest.php`):
- `POST /api/trips/{id}/photo` multipart field `photo`,
  `DELETE /api/trips/{id}/photo`
- `PUT /api/participants/{id}/invoice/custom`
  `{description, due_date, terms, note}`; field peserta
  `invoice_custom_description/terms`, `invoice_due_date`
- `GET /api/trips/{id}/seat-map/share-link` → `{data:{url, share_url,
  share_expires_at, share_text, share_wa_link}}`
- `PUT/DELETE /api/marketing/contents/{id}`,
  `PUT/DELETE /api/marketing/ideas/{id}` dengan field caption,
  scheduled_at, views, engagement, likes, comments, shares, saves,
  new_followers
- `POST /api/marketing/followers` `{platform, followers, recorded_at}`
  (snapshot per platform; laporan marketing mengembalikan
  `followers_by_platform`)
- `GET /api/reports/refund-reschedule`; field peserta `refund_note`,
  `refunded_at` ikut di respons peserta
- `PUT /api/invoice-signers/{id}` menerima `remove_signature: true`
- Pembayaran/pelunasan menerima `method`, `paid_at`, `note`,
  `idempotency_key`; import menerima `idempotency_key`;
  invoice menerima `limit`/`offset` dan mengembalikan total.

## Signing rilis
`android/app/build.gradle.kts` membaca keystore dari env CI
(`KEYSTORE_PATH`, `KEYSTORE_PASSWORD`, `KEY_ALIAS`, `KEY_PASSWORD` —
GitHub Actions secrets, keystore di-decode ke file sementara runner)
atau `android/key.properties` lokal (di-.gitignore; contoh di
`android/key.properties.example`). **Keystore/sandi tidak pernah
di-commit.** Bila secret belum ada, build release tetap jalan dengan
debug key + peringatan di log Gradle: cukup install manual, **belum
layak Play Store** sampai keystore rilis diatur.

## Build & verifikasi
Audit 1.1.0 diverifikasi dengan Flutter 3.50.3 / Dart 3.14.3:
`flutter pub get` sukses (`pubspec.lock` diregenerasi; dependensi baru
`file_picker`, `qr_flutter` dihapus), `flutter analyze` **0 error**
(12 info: deprecation cupertino/material + use_build_context_synchronously),
`flutter test` **24/24 lolos**. Build APK release dicoba tetapi gagal
di Gradle daemon VM ("new daemon was started but could not be
connected to", masalah lama VM ini) sebelum signing terverifikasi —
build APK tetap perlu CI/laptop:
`flutter build apk --release`.
Mockup UI ada di folder mockup/.
