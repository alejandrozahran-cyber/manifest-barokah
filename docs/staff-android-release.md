# Distribusi Android internal (My Team Barokah)

Menu **Settings → Download Aplikasi Android** (`/aplikasi-android`) bisa
dibuka oleh empat role staf yang valid dan sudah mengganti sandi awal.
Tamu dan akun tanpa role staf tidak boleh mengunduh. Tidak ada daftar APK
publik, tautan GitHub, token GitHub, endpoint unggah, atau publikasi otomatis.
Secara bawaan menu menampilkan **Belum tersedia untuk staf**.

## Sebelum membuka unduhan

1. Ambil **APK kandidat produksi bertanda tangan** dari run CI main yang
   disetujui, bukan debug APK dari PR/tes. Simpan salinan aman yang sama
   sebelum artefak GitHub kedaluwarsa.
2. Jalankan `apksigner verify --verbose --print-certs APK` dengan Android
   Build Tools. Harus lulus, dan SHA-256 sertifikat harus sama persis dengan
   fingerprint produksi yang telah disetujui
   (`ANDROID_RELEASE_CERT_SHA256`). Jangan menerima fingerprint yang
   sekadar dibaca dari kandidat sebagai fingerprint yang diharapkan.
3. Periksa package id `id.barokahtour.barokah_manifest`, versionName
   dan versionCode menggunakan `aapt2 dump badging APK`. Catat commit CI,
   ukuran byte sebenarnya, hash SHA-256 file, dan fingerprint signer.
   Di PowerShell, `Get-FileHash APK -Algorithm SHA256` dan
   `(Get-Item APK).Length` menampilkan hash dan ukuran.
4. Pilot di satu HP tanpa uninstall/menghapus data, lalu validasi perangkat
   penerima dan pengirim dengan akun uji yang tidak membangkitkan alarm
   operasional nyata. Cek versi, login, GPS locked/background, SOS
   multi-insiden, FCM dan suara, kamera struk, offline/reconnect, dan
   cetak. Jika signer APK sebelumnya berbeda, **jangan uninstall**:
   dokumentasikan dan putuskan migrasi aman bersama pemilik.
5. Hanya setelah pilot lulus dan pemilik menyetujui distribusi staf,
   pengelola melakukan publikasi manual berikut.

## Publikasi manual (Hostinger, hanya Manifest)

- Folder rilis harus **folder nyata** di samping root Laravel, bukan symlink.
  Contoh: bila root app adalah
  `/home/<akun>/domains/manifest.barokahevent.com/public_html`,
  pakai `/home/<akun>/domains/manifest.barokahevent.com/private-app-releases`.
  Jangan menaruh APK dalam `public_html`, `public/`, public storage,
  atau domain utama `barokahevent.com`. Folder milik akun hosting/worker
  Manifest dengan mode **0700**; APK regular file tunggal (bukan symlink
  ataupun hardlink), mode **0600** atau **0400**.
- Upload menggunakan akses privat pengelola dengan nama tetap sesuai
  versionCode: `my-team-barokah-<versionCode>.apk`. Beri versi baru dengan
  kode yang meningkat; jangan timpa file yang masih dilayani.
- Verifikasi ulang ukuran + hash file hasil upload dengan nilai kandidat
  yang lulus; APK maksimal 200 MiB. Siapkan ruang privat tambahan sebesar
  APK untuk snapshot tiap unduhan aktif. Tidak perlu mengubah database.
- Set konfigurasi ini pada **.env Manifest di server saja** (jangan commit).
  Ganti semua placeholder dengan hasil verifikasi yang benar. Biarkan
  `STAFF_ANDROID_RELEASE_ENABLED=false` sampai file dan metadata benar,
  lalu setelah pemilik menyetujui rilis staf set `true`:

  ```dotenv
  STAFF_ANDROID_RELEASE_ENABLED=false
  STAFF_ANDROID_RELEASE_DIR=/home/<akun>/domains/manifest.barokahevent.com/private-app-releases
  STAFF_ANDROID_VERSION=<versionName-X.Y.Z>
  STAFF_ANDROID_VERSION_CODE=<versionCode>
  STAFF_ANDROID_SIZE=<ukuran-byte>
  STAFF_ANDROID_SHA256=<sha256-file-64-hex-lowercase>
  STAFF_ANDROID_SIGNER_SHA256=<sha256-signer-produksi-64-hex-lowercase>
  STAFF_ANDROID_COMMIT=<sha-commit-main-40-hex-lowercase>
  ```

- Terapkan perubahan konfigurasi Laravel dengan prosedur cache config
  Manifest yang disetujui pengelola. Pastikan halaman staf memperlihatkan
  versi yang benar, login tamu tidak dapat mengunduh, unduhan staf diawali
  dari URL Manifest yang sama, dan checksum unduhan identik.
- Jika perlu menghentikan distribusi, set flag kembali ke `false` dan
  terapkan konfigurasi. Jangan menghapus aplikasi di perangkat staf.

Server memverifikasi ulang byte SHA-256, ukuran persis, lokasi dan bentuk
file, dengan metadata yang dipegang terpisah (konfigurasi tepercaya).
Verifikasi **tanda tangan APK** dilakukan menggunakan Android Build Tools
sebelum mengisi metadata; PHP memvalidasi identitas byte terverifikasi
tersebut, bukan menjalankan apksigner pada tiap request. File rusak, tidak
ada, terlalu besar, permission terlalu longgar, atau metadata tidak lengkap
menutup unduhan. Unduhan memakai snapshot disk di folder privat yang di-hash sambil
disalin, dengan nama dihapus sebelum penyalinan; bukan membuka ulang
path setelah verifikasi. Unduhan dibatasi per
akun dan tidak mendukung HTTP Range; jika koneksi putus, ulangi unduhan.
