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
- Laporan Pengeluaran Trip (`lib/laporan_tl_page.dart`): TL
  membuat laporan sendiri (tanggal + trip apa, pengeluaran
  tanpa kategori: keterangan bebas, nominal, foto bukti
  opsional, total server); Owner/Admin/marketing melihat
  semua (marketing read-only). Kalkulator glass
  (`lib/kalkulator_glass.dart`, logika murni tanpa eval)
  dari form pengeluaran + menu laporan, "Pakai hasil"
  masuk ke nominal.
- Sharelock Lapangan + **SOS darurat** (`lib/sharelock_page.dart`,
  `lib/sos_darurat.dart`, logika murni `lib/sharelock_baterai.dart`):
  peta 2D ringan mirip Google Maps (default jalan OSM,
  satelit Esri 2D pilihan, tanpa terrain/tilt) + berbagi
  lokasi langsung ala WhatsApp (pilih 15 menit/1 jam/
  8 jam/Sampai saya matikan, sisa waktu, berhenti otomatis,
  perpanjang/ubah durasi, notifikasi `sharelock_started`
  biasa bukan alarm) + GPS **hemat baterai adaptif**
  (pengaturan Seimbang default/Akurat tersimpan di
  SharedPreferences): bergerak GPS maksimum kirim 5–10 detik,
  diam terbukti 2,5 menit (<10 m + kecepatan rendah) turun hemat
  (GPS 20 m/30 detik, heartbeat 90 detik, `client_mode`
  `live`/`hemat` ke `POST /api/sharelock/location`, ambang basi
  server 5 menit jadi status tetap nyala), bergerak lagi naik
  live + kirim segera; posisi sama tidak dikirim ulang sebelum
  heartbeat. SOS aktif milik sendiri mengabaikan hemat (GPS
  3 m/3 detik maksimum, kirim tiap 5 detik, sharelock menyala
  otomatis bila belum nyala; matikan manual selama SOS yang sama
  dihormati) sampai ditangani/dibatalkan. Polling status peta
  terlihat 15 detik (5 detik bila SOS aktif), background 120
  detik (30 detik bila SOS aktif); foreground service/notifikasi
  Android hanya selama sharelock nyala. Tanpa klaim persen
  baterai — harus diukur di HP lapangan;
  tombol SOS merah tahan 2 detik + konfirmasi + pesan opsional
  mengirim lokasi ke `POST /api/sos`. Semua akun login polling
  `GET /api/sos/active` tiap 12 detik selama aplikasi terbuka:
  penerima mendapat notifikasi Android ongoing yang **tidak bisa
  digeser/dimatikan** (bunyi alarm sistem berulang
  `FLAG_INSISTENT`, getar, fullScreenIntent) + layar merah penuh
  yang tidak bisa ditutup/back. Alarm hanya berhenti setelah
  ditangani Owner/Admin (`POST /api/sos/{id}/ack`) atau
  dibatalkan pengirim (`POST /api/sos/{id}/cancel`); penerima
  lain hanya bisa Lihat Peta/Telepon/WhatsApp. Push FCM
  (`lib/fcm_sos.dart`, `lib/fcm_sos_payload.dart`,
  `ManifestFcmService.kt`) membangunkan HP penerima walau
  aplikasi ditutup total/dibunuh Android, dengan notifikasi
  alarm native yang sama; polling tetap penentu keadaan akhir.
  FCM baru aktif sesudah langkah "Aktivasi FCM SOS" di bawah —
  sebelum itu aplikasi menampilkan status "FCM belum aktif"
  (Lainnya → Status FCM SOS) dan SOS hanya lewat polling.
  Android 14+ fullScreenIntent butuh izin pengguna
  (tombol pengaturan tampil di layar SOS bila belum diberikan).
  iOS belum ada folder `ios/`; saat dibuat wajib entitlement
  time-sensitive + background modes remote-notification/location
  (critical alert butuh persetujuan Apple, tidak diklaim).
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
- Daftar Advance/Estimates/PO/Inventory/Receipts berpaginasi server
  (`page`/`per_page=50`, tombol Muat Lebih Banyak mengambil halaman
  berikutnya, render kartu bertahap 30); picker Inventory (form PO)
  dan picker Invoice (form Receipt) juga berpaginasi + pencarian
  server, tidak mentok 50 pertama.
- Edit Invoice Advance mengirim `expected_paid` (paid saat form
  dibuka) seperti web, agar kwitansi yang masuk setelah form dibuka
  tidak tertimpa form lama.
- Qty/persen/stok >2 desimal ditolak di form (banner di preview +
  pesan saat simpan), samakan validasi server `decimal:0,2`; persen
  invalid tidak diam-diam menjadi 0%.
- Hapus di semua modul adalah soft-delete ke **Sampah**
  (Lainnya → Sampah: pulihkan / hapus permanen, berpaginasi per
  jenis); teks konfirmasi mengatakannya jujur.
- **Token API** (Lainnya → Token API): daftar perangkat login,
  cabut satu token / semua token lain. Logout offline jujur: token
  lokal dihapus tetapi token server mungkin masih hidup.
- PDF lokal: teks WinAnsi (aksen/tanda baca dipertahankan), logo
  Barokah di kop, gambar tanda tangan server tertanam bila tersedia
  (fallback garis + nama), tanggal invoice asli dari server (bukan
  hari ini; baris dihilangkan bila server belum mengirimnya).
- Denah default mengikuti kuota trip; tukar kursi/preset/chip layout
  rollback ke tampilan sebelumnya bila server gagal menyimpan.
- Unduh backup diperingatkan sensitivitasnya (seluruh database);
  kegagalan WhatsApp/share sheet selalu ditampilkan ke admin.
- Link eksternal hanya HTTPS ke `wa.me`/`api.whatsapp.com`/
  `manifest.barokahevent.com`; gambar server (foto/TTD) hanya HTTPS
  dari `manifest.barokahevent.com`.

## Keandalan mutasi
- Guard double-tap semua aksi mutasi (kunci per aksi).
- Simpan sukses tapi reload gagal **tidak** dilaporkan gagal simpan;
  pesan membedakan dan melarang mengulang agar tidak dobel.
- Idempotency key (header `Idempotency-Key` + field `idempotency_key`)
  merata: pembayaran (sidik isi penuh), pelunasan, refund, reschedule,
  buat/edit/duplikat trip, buat/edit peserta, backup, import (sidik
  isi penuh semua baris/kolom), hapus (DELETE) semua modul, buat/edit
  invoice Advance, estimate, purchase order, inventory, movement
  stok, receipt, convert estimate/PO, restore/hapus permanen Sampah,
  dan cabut token. Key stabil untuk retry isi yang sama (bertahan
  melewati tutup-buka dialog), isi berubah memakai key baru, dan key
  dilupakan setelah sukses. Endpoint server yang belum menghormati
  key (mis. buat trip/peserta, refund, backup) tetap menerima header
  ini; perlindungan dobelnya aktif penuh setelah server
  menghubungkannya ke `Idempotency::api`.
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
tidak terpotong di halaman pertama; daftar Advance/Temple memakai
pagination server `page`/`per_page` dengan tombol Muat Lebih Banyak.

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

## Aktivasi FCM SOS (sekali, oleh Zahran)

Kode FCM sudah terpasang, tetapi **belum aktif** sampai langkah
ini selesai. Tanpa langkah ini aplikasi tetap jalan normal
(SOS lewat polling saat aplikasi terbuka, status "FCM belum
aktif" di Lainnya → Status FCM SOS). **Jangan pernah mengirim
password Google, file kunci, atau isi `google-services.json` /
service account lewat chat, dan jangan commit file itu ke repo
publik ini** (sudah di-`.gitignore`).

1. Buka [Firebase Console](https://console.firebase.google.com)
   dan login dengan akun Google sendiri. Buat proyek baru
   (mis. "Barokah Manifest"; Google Analytics boleh dimatikan).
2. Di proyek itu: **Add app → Android**. Package name persis:
   `id.barokahtour.barokah_manifest` (nickname bebas, SHA-1
   boleh dikosongkan untuk FCM). Unduh **`google-services.json`**
   yang ditawarkan.
3. Letakkan file itu persis di **`flutter/android/app/google-services.json`**
   (sejajar `build.gradle.kts`). Plugin Gradle google-services
   diterapkan otomatis hanya bila file ini ada; build tanpa file
   ini tidak crash, hanya FCM-nya belum aktif.
4. Kunci server: Firebase Console → ⚙️ Project settings →
   **Service accounts** → **Generate new private key**. File JSON
   yang terunduh adalah kunci rahasia server: unggah ke server
   Manifest di **luar `public_html`** (mis. folder home hosting,
   bukan folder web/repo), lalu isi `.env` server:
   `FCM_PROJECT_ID=<project id Firebase>` dan
   `FCM_CREDENTIALS_PATH=<path absolut file kunci di server>`.
   Jangan taruh kunci ini di aplikasi HP, repo, atau chat.
5. Build ulang APK dan install di HP tim. Lokal:
   `flutter pub get` lalu `flutter build apk --release`
   (file langkah 3 sudah di tempatnya). Lewat CI GitHub
   Actions (workflow Build APK): file itu tidak di-commit,
   jadi simpan sebagai secret repo sekali saja —
   di laptop Windows, buka PowerShell dan salin base64 file
   unduhan Firebase ke clipboard (sesuaikan foldernya bila
   file tidak di Downloads):

   ```powershell
   [Convert]::ToBase64String([IO.File]::ReadAllBytes("$env:USERPROFILE\Downloads\google-services.json")) | Set-Clipboard
   ```

   Lalu di repo GitHub: **Settings → Secrets and variables →
   Actions → New repository secret**, nama persis
   **`GOOGLE_SERVICES_JSON_B64`**, nilai tempel dari clipboard
   tadi, simpan. Jangan kirim nilai base64/file itu lewat chat.
   Workflow menulis `flutter/android/app/google-services.json`
   dari secret itu sebelum `flutter pub get`; bila secret
   kosong build tetap jalan dengan peringatan di log dan APK
   tanpa FCM.
   Setiap HP login sekali agar token perangkatnya terdaftar ke
   server (`POST /api/device-token` otomatis sesudah login;
   logout menghapusnya).
6. Di tiap HP penerima: izinkan **notifikasi** Barokah Manifest,
   dan di Android 14+ izinkan **notifikasi layar penuh**
   (Pengaturan → Aplikasi → Barokah Manifest → Notifikasi →
   "Izinkan notifikasi layar penuh" / tombol di layar SOS).
   HP dengan penghemat baterai agresif (Xiaomi/Oppo/Vivo dll):
   izinkan aplikasi berjalan di latar belakang/autostart agar
   push tidak ditahan.
7. Tes: tutup total aplikasi di HP penerima (geser dari recent
   apps, kunci layar), lalu kirim SOS dari HP lain. Alarm merah
   harus berbunyi terus dan tidak bisa digeser; ketuk membuka
   aplikasi ke peta/layar SOS. Tangani SOS dari Owner/Admin —
   alarm di HP penerima harus berhenti sendiri
   (`sos_resolved`). Ulangi tes sesudah HP restart.

Catatan batas: iOS/APNs belum ada (belum ada folder `ios/`);
FCM Android butuh Google Play Services di HP penerima; pengguna
yang mematikan izin notifikasi/channel SOS di pengaturan HP
tidak bisa dipaksa dari aplikasi.

## Signing rilis
`android/app/build.gradle.kts` membaca keystore dari env CI
(`KEYSTORE_PATH`, `KEYSTORE_PASSWORD`, `KEY_ALIAS`, `KEY_PASSWORD`)
atau `android/key.properties` lokal (di-.gitignore bersama
`*.jks`/`*.keystore`/`*.p12`/`*.pfx`; contoh di `android/key.properties.example`).
**Keystore/sandi tidak pernah di-commit.**

Langkah mengaktifkan signing rilis di GitHub Actions
(`.github/workflows/build-apk.yml`, salinan di `tool/build-apk-workflow.yml.txt`):

1. Pastikan identitas package dan fingerprint SHA-256 APK yang benar-benar
   terpasang di HP staf dengan `apksigner verify --print-certs old.apk`.
   Jika memungkinkan, gunakan kembali keystore lama yang TEPAT. Dua APK
   dengan sertifikat berbeda tidak dapat saling memperbarui. Jangan
   menyuruh staf uninstall, sebelum semua kiriman tersinkron dan migrasi
   di satu HP uji berhasil.
2. Bila kunci lama tidak dapat dipulihkan, buat keystore permanen HANYA
   setelah keputusan migrasi pemilik; simpan cadangan terenkripsi di
   luar repo. Jangan kirim sandi atau kunci melalui chat.
3. Di GitHub → Settings → Environments, buat `android-release`, batasi
   deployment branch ke `main`, dan aktifkan reviewer wajib bila didukung.
   Simpan **environment secrets** `KEYSTORE_BASE64`, `KEYSTORE_PASSWORD`,
   `KEY_ALIAS`, dan `KEY_PASSWORD` (bukan repository secrets). Simpan
   SHA-256 sertifikat yang disetujui di environment variable
   `ANDROID_RELEASE_CERT_SHA256` (64 digit hex). Fingerprint bukan kunci
   privat. Untuk APK staf wajib tersedia `GOOGLE_SERVICES_JSON_B64`
   (konfigurasi FCM server/APK juga perlu diuji di perangkat asli).
4. PR/push main dan dispatch default hanya menguji build tanpa kunci
   produksi dan tanpa upload APK staf. Untuk membuat kandidat rilis,
   buka workflow Build APK → Run workflow dari `main`, centang input
   `release`, lalu setujui environment bila ada reviewer. Job rilis baru
   berjalan sesudah job tes/build lulus. Konfigurasi tidak lengkap atau
   fingerprint berbeda memblokir rilis: Gradle wajib memakai signing
   produksi, dan apksigner harus memverifikasi satu signer yang tepat.
   Artifact kandidat rilis disimpan 3 hari. Repo publik: artifact dapat
   diakses pengguna GitHub; jangan masukkan data pribadi/secret di APK.
   Ini bukan instruksi distribusi; hanya uji satu perangkat dahulu.
5. Gunakan versionCode yang lebih tinggi dari APK terpasang
   (kandidat 1.8.2+13); uji install-in-place dengan sertifikat sama
   dan server staging sebelum distribusi.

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
