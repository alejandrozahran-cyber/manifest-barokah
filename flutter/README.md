# Barokah Manifest — Flutter

Aplikasi HP Barokah Manifest (Admin saja, Bahasa Indonesia) dengan desain
iOS-style rapi, glassmorphism (kaca buram, blur, border tipis transparan),
premium mewah, aksen Vivid Azure #00AAFF + kuning #FFBC11, ikon Barokah.

## Layar
Login admin • Dashboard (uang masuk, trip aktif, peserta, sisa kursi) •
Daftar Trip dari server •
Manifest Peserta (filter Belum DP/Sudah DP/Lunas, Tagih WA, Catat Bayar, Check-in, catatan peserta tambah/edit/hapus + tanda ★ penting) •
Notifikasi admin (lonceng + badge di header, peserta baru/pembayaran/reminder H-5, tandai dibaca) •
Reminder H-5 • Lainnya: Laporan per Sumber Lead, Check-in Hari H,
Import CSV/Excel, Refund & Reschedule, Backup, Pengaturan API Server.
Navigasi bawah kaca melayang ala iOS.

## Data & API
Server default aplikasi langsung https://manifest.barokahevent.com.
Login memakai akun admin server (adminzahran / adminsyifa), token Bearer
tersimpan di HP, lalu dashboard, trip, peserta, reminder H-5, notifikasi,
denah duduk, dan digital marketing dimuat dari API. Tidak ada data dummy
atau fallback demo: bila server tidak terjangkau, login menampilkan error.
URL masih bisa diganti di Lainnya → Pengaturan API Server bila server pindah.
Endpoint yang tersedia: GET /api/trips, POST /api/trips,
GET /api/trips/{id}/participants, POST /api/trips/{id}/participants,
POST /api/participants/{id}/payments, POST /api/participants/{id}/check-in,
GET /api/reminders, GET/POST /api/participants/{id}/notes,
PUT/DELETE /api/notes/{id}, GET /api/notifications,
POST /api/notifications/{id}/read, POST /api/notifications/read-all,
GET /api/reports/lead-sources, POST /api/import,
POST /api/backup, GET /api/me, POST /api/logout.
Auth token bearer (hash SHA-256 di DB, kedaluwarsa 30 hari, bisa revoke) —
bukan Sanctum, karena Sanctum tidak bisa diinstall di lingkungan build
saat itu; kontrak JSON lengkap ada di README proyek Laravel.
Server Laravel live HTTPS di manifest.barokahevent.com; ganti password
bawaan admin sebelum dipakai operasional.

## Build
Flutter 3.35.1 + JDK 17 + Android SDK 35 sudah terpasang di VM
(~/workspace/flutter, ~/workspace/jdk17, ~/workspace/android-sdk).
flutter pub get OK, flutter analyze bersih (hanya info deprecation withOpacity),
flutter test lolos 1/1.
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
