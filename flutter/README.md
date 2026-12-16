# Barokah Manifest — Flutter

Aplikasi HP Barokah Manifest (Admin saja, Bahasa Indonesia) dengan desain
iOS-style rapi, glassmorphism (kaca buram, blur, border tipis transparan),
premium mewah, aksen Vivid Azure #00AAFF + kuning #FFBC11, ikon Barokah.

## Layar
Login admin • Dashboard (uang masuk, trip aktif, peserta, sisa kursi) •
Daftar Trip dari server •
Manifest Peserta (filter Belum DP/Sudah DP/Lunas, Tagih WA, Catat Bayar, Check-in, catatan peserta tambah/edit/hapus + tanda ★ penting) •
Notifikasi admin (lonceng + badge di header, peserta baru/pembayaran/reminder H-5, tandai dibaca) •
Reminder H-5 • Lainnya: Laporan lengkap, Check-in Hari H, Import Peserta
(tempel CSV + template), Refund & Reschedule, Backup (daftar/buat/unduh),
Penanda Tangan Invoice (termasuk upload gambar TTD dari galeri, edit via multipart POST _method=PUT), Audit Log berpaginasi, Ganti Password. Buat/edit/hapus trip dan
peserta, pelunasan, hapus pembayaran, dan terbitkan invoice juga native
langsung di aplikasi (konfirmasi sebelum hapus/refund).
Navigasi bawah kaca melayang ala iOS.

## Data & API
Server aplikasi DIKUNCI ke https://manifest.barokahevent.com (tidak ada
field ganti URL bebas, demi keamanan token). Login memakai akun admin
server; token Bearer tersimpan di secure storage (Android Keystore),
bukan SharedPreferences plaintext, dan tidak ikut backup Android.
Auto-login memvalidasi token ke GET /api/me; Logout di menu Lainnya
mencabut token di server + menghapusnya dari HP. Dashboard, trip,
peserta, reminder H-5, notifikasi, denah duduk, pengaturan invoice
(GET/PUT /api/invoice-settings), dan digital marketing dimuat dari API
secara paralel. Tidak ada data dummy: endpoint non-kritis yang gagal
menampilkan banner peringatan, dan bila server tak terjangkau aplikasi
menampilkan snapshot data terakhir tersimpan (tanpa token/password)
dengan banner jujur. Semua fitur admin kini native di aplikasi.
Endpoint yang dipakai: GET/POST /api/trips, PUT/DELETE /api/trips/{id},
GET/POST /api/trips/{id}/participants, PUT/DELETE /api/participants/{id},
POST /api/participants/{id}/payments, DELETE /api/payments/{id},
POST /api/participants/{id}/pay-off, /refund, /reschedule, /check-in,
POST /api/participants/{id}/invoice/issue, GET/PUT /api/invoice-settings,
GET/POST /api/invoice-signers, PUT/DELETE /api/invoice-signers/{id},
POST /api/invoice-signers/{id}/default, GET /api/reminders,
GET/POST /api/participants/{id}/notes, PUT/DELETE /api/notes/{id},
GET /api/notifications, POST /api/notifications/{id}/read,
POST /api/notifications/read-all, GET /api/reports/lead-sources,
GET /api/trips/{id}/report, POST /api/import, GET /api/backups,
POST /api/backup, GET /api/backups/{name}/download, GET /api/audit-log,
POST /api/change-password, GET /api/me, POST /api/logout.
Auth token bearer (hash SHA-256 di DB, kedaluwarsa 30 hari, bisa revoke) —
bukan Sanctum, karena Sanctum tidak bisa diinstall di lingkungan build
saat itu; kontrak JSON lengkap ada di README proyek Laravel.
Server Laravel live HTTPS di manifest.barokahevent.com; ganti password
bawaan admin sebelum dipakai operasional.

## Build
Flutter 3.35.1 (Dart 3.9) di VM lebih tua dari constraint pubspec
(url_launcher ^6.3.3/shared_preferences ^2.5.6 butuh Dart ^3.11, CI
memakai stable terbaru), jadi `flutter pub get` di VM gagal version
solving dan pubspec.lock belum bisa diregenerasi di VM — regenerasi
lock di CI/Flutter terbaru. Verifikasi audit dilakukan di salinan
sementara dengan constraint diturunkan: analyze tanpa error
(7 info use_build_context_synchronously lama) dan test lolos.
APK BELUM berhasil di-build di VM ini: Gradle daemon tidak bisa connect
ke proses daemon-nya sendiri ("first result from the daemon was empty")
meski sudah dicoba --no-daemon, GRADLE_USER_HOME khusus, memori kecil,
nonProxyHosts localhost. Build di laptop dengan perintah:
  flutter build apk --release

## Build APK lewat GitHub Actions (CI)
Workflow `.github/workflows/build-apk.yml` sudah disiapkan: trigger manual
(workflow_dispatch, tombol "Run workflow" di tab Actions) + otomatis tiap
push ke branch main. Isinya: setup Java 21 + Flutter stable, pub get,
analyze, test, `flutter build apk --release`, lalu upload artifact
`barokah-manifest-apk` berisi file `barokah-manifest.apk` yang bisa
diunduh dari halaman run Actions.
Catatan jujur:
- Push perubahan flutter/** ke main menjalankan build APK otomatis.
- APK hasil CI ditandatangani debug key (signingConfig debug di
  android/app/build.gradle.kts) sampai keystore rilis diatur. Cukup untuk
  install manual di HP admin, belum untuk Play Store.
Mockup UI ada di folder mockup/.
