# Barokah Manifest — Flutter

Aplikasi HP Barokah Manifest (Admin saja, Bahasa Indonesia), versi
**1.2.0+3**. Desain terang premium: latar putih/abu sangat muda, kartu
putih, aksen Vivid Azure #00AAFF secukupnya + kuning #FFBC11 (chip,
banner, dan overlay login memakai azure muda, tidak biru kuat), ringan
untuk HP RAM 4GB (list lazy `ListView.builder`, decode foto dibatasi
`cacheWidth`, reload parsial, tanpa blur berat).

QR Code & check-in **ditunda/dihapus** (keputusan Zahran): tidak ada
kode QR/check-in di aplikasi ini.

## Layar & fitur
- Login admin + auto-login: token divalidasi dulu ke `/api/me`;
  cache offline terenkripsi hanya dibuka bila jaringan/server gagal
  (bukan 401), cache terikat token yang sama, dan umur cache maksimal
  3 hari. Cache lama tanpa metadata token/tanggal tidak dibuka.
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

## InvoiceTemple (Invoice Advance/Estimate/PO/Inventory/Receipt)
- Qty item dan stok desimal (mis. `2,5`) tidak terpotong; tampil dan
  terkirim sebagai desimal.
- Discount/tax bisa persen atau nominal Rp. Mode nominal mengirim
  persen `null` + `discount_amount`/`tax_amount` (semantik server:
  persen terisi menang atas nominal), sehingga edit dokumen nominal
  tidak hilang dan lembar/PDF invoice totalnya benar.
- Item Purchase Order bisa di-link ke barang Inventory
  (`inventory_item_id`); stok barang ter-link bertambah saat PO
  di-convert (dikerjakan server).
- Adjust stok ke 0 didukung (lewat update stok karena endpoint
  movement server mewajibkan qty > 0; catatan movement tidak tercatat
  pada jalur 0 ini).
- Receipt dari invoice lunas tidak lagi terisi nominal total;
  form memperingatkan dan menolak nominal melebihi sisa.
- PDF lokal Estimate, Purchase Order, dan Receipt (selain invoice).
- Daftar modul dirender bertahap (30 kartu + Muat Lebih Banyak),
  tab hub dimuat ulang saat diaktifkan kembali agar tidak basi
  lintas modul, dan respons pencarian/filter lama dibuang (race guard).
- Link eksternal hanya HTTPS ke `wa.me`/`api.whatsapp.com`/
  `manifest.barokahevent.com`; gambar server (foto/TTD) hanya HTTPS
  dari `manifest.barokahevent.com`.

## Keandalan mutasi
- Guard double-tap semua aksi mutasi (kunci per aksi).
- Simpan sukses tapi reload gagal **tidak** dilaporkan gagal simpan;
  pesan membedakan dan melarang mengulang agar tidak dobel.
- Idempotency key (header `Idempotency-Key` + field `idempotency_key`)
  pada pembayaran, pelunasan, import, buat/edit invoice Advance,
  estimate, purchase order, inventory, movement stok, receipt, dan
  convert estimate/PO; key sama dipakai ulang untuk retry isi yang
  sama, isi berubah memakai key baru. Catatan: backend saat ini baru
  menghormati key untuk pembayaran/pelunasan/import — endpoint
  invoice/Temple perlu dihubungkan ke `Idempotency::api` di server
  agar perlindungan dobelnya aktif penuh.
- Reload parsial per bagian (peserta/notifikasi/reminder/marketing/
  pengaturan invoice), bukan muat ulang penuh setiap simpan.

## Data, cache & API
Server DIKUNCI ke https://manifest.barokahevent.com. Token Bearer di
secure storage (Android Keystore). Snapshot cache offline
**terenkripsi** di `flutter_secure_storage` + gzip (bukan
SharedPreferences plaintext; cache plaintext lama dimigrasikan sekali
lalu dihapus), tanpa token/password. Cache hanya dibuka setelah
validasi token gagal karena jaringan/server (bukan 401), terikat
sidik token sesi yang sama, dan kedaluwarsa setelah 3 hari.
Trip, peserta per trip, dan notifikasi dimuat mengikuti pagination
server (semua halaman, peserta dengan konkurensi terbatas) agar
tidak terpotong di halaman pertama; endpoint daftar
invoice/Temple belum berpaginasi di server, jadi APK membatasi
render kartunya secara bertahap.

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
Perbaikan audit 1.2.0 diverifikasi di salinan cek dengan Flutter
3.35.1 / Dart 3.9.0 (SDK lokal VM; dependensi di salinan dipin ke
versi kompatibel dan `scrollCacheExtent` diganti `cacheExtent` hanya
di salinan karena API itu belum ada di SDK lama — file proyek tetap
menargetkan Flutter baru): `flutter analyze` **0 error** (8 info
`use_build_context_synchronously` lama), `flutter test` **48/48
lolos** (38 lama + 10 regresi audit). Di folder proyek asli,
`flutter pub get`/`analyze`/`test` belum bisa jalan dengan SDK lokal
karena dependensi terbaru butuh Dart ^3.11 — jalankan di CI/laptop
dengan Flutter terbaru sebelum rilis, lalu build APK:
`flutter build apk --release`.
Mockup UI ada di folder mockup/.
