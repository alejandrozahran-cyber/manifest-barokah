# Runbook deploy & rollback — Barokah Manifest (Hostinger)

Target: `manifest.barokahevent.com` (subdomain terpisah, PHP 8.4).
**Batas keras:** situs guidebook `barokahevent.com` tidak disentuh sama
sekali — folder, database, dan cron-nya terpisah dari aplikasi ini.

## Struktur di server

- Kode aplikasi di folder di luar docroot bila memungkinkan, mis.
  `~/domains/barokahevent.com/manifest-app/`; docroot subdomain
  `manifest.barokahevent.com` diarahkan ke `manifest-app/public`.
- Bila panel hanya mengizinkan docroot = folder subdomain, taruh kode di
  folder itu dan arahkan docroot ke subfolder `public/`-nya. Yang tidak
  boleh: `.env`, `storage/`, dan `vendor/` bisa diakses dari browser.
- Binary PHP 8.4 Hostinger biasanya `/usr/bin/php8.4` atau
  `/opt/alt/php84/usr/bin/php` — verifikasi dulu: `php8.4 -v` /
  `which php`. Semua perintah artisan di bawah memakai binary itu
  (ditulis `php8.4`); jangan pakai `php` bawaan bila versinya bukan 8.4.

## Deploy (update dari GitHub)

1. **Backup dulu**: dari aplikasi (menu Backup) atau
   `php8.4 artisan backup:database`. Pastikan file `.json.enc` +
   `.sha256` terbuat. Simpan juga salinan `.env` dan database di luar
   folder aplikasi.
2. Ambil kode terbaru ke folder aplikasi (git pull / upload), **tanpa**
   menimpa `.env`, `storage/`, `public/images/trips/`, dan database.
3. `php8.4 $(which composer) install --no-dev --optimize-autoloader`
   (atau `composer install` bila composer memakai PHP 8.4 yang sama).
4. Periksa `.env`: `APP_ENV=production`, `APP_DEBUG=false`,
   `APP_URL=https://manifest.barokahevent.com`, `APP_KEY` **tetap yang
   lama** (backup terenkripsi + signed URL TTD bergantung padanya —
   mengganti `APP_KEY` membuat backup lama tidak bisa di-restore).
5. Migrasi: `php8.4 artisan migrate --force`
   (migrasi audit bersifat aditif: soft-delete, snapshot harga,
   idempotency, custom invoice, snapshot follower).
6. **Pindah TTD lama dari public** (sekali saja): upload tanda tangan
   lama di `public/images/signatures/` dipindah ke
   `storage/app/private/signatures/`, lalu path di tabel
   `invoice_signers` diubah dari `images/signatures/<file>` menjadi
   `private/signatures/<file>`. Setelah itu file di `public/` dihapus
   agar tidak bisa diakses langsung; aplikasi menyajikannya lewat
   signed URL sementara. TTD bawaan Syifa sudah privat
   (`resources/private/`), tidak perlu dipindah.
7. Permission: `storage/` dan `bootstrap/cache/` writable oleh user
   web server (umumnya `755` folder / `644` file, kepemilikan user
   hosting); `public/images/trips/` writable untuk upload foto trip.
8. Cache: `php8.4 artisan config:cache && php8.4 artisan route:cache
   && php8.4 artisan view:cache`.
9. **Cron scheduler** (wajib agar reminder/backup/prune jalan):
   di hPanel → Cron Jobs, tiap menit:
   `* * * * * cd /path/ke/manifest-app && /usr/bin/php8.4 artisan schedule:run >> /dev/null 2>&1`
   Tanpa cron ini reminder H-5 terjadwal, backup harian 02.00,
   dan pruning Senin 03.00 **tidak berjalan** (reminder juga ter-sync
   saat halaman notifikasi dibuka, tapi jangan mengandalkan itu).
10. Verifikasi: buka situs (login admin), cek daftar trip, buka satu
    invoice + gambar TTD tampil, buka denah + link publiknya, cek menu
    Sampah, dan `POST /api/login` dari APK (login Flutter berhasil,
    data trip tampil). Cek `storage/logs/laravel.log` tidak ada error
    baru.

## Rollback

1. Kembalikan kode ke commit sebelumnya (git checkout commit lama /
   upload ulang), tanpa menimpa `.env`/`storage`/database.
2. `composer install --no-dev --optimize-autoloader`, lalu cache ulang
   (langkah 8 di atas).
3. Migrasi audit tidak perlu di-rollback untuk kode lama (kolom/tabel
   tambahan diabaikan kode lama). Jangan menjalankan
   `migrate:rollback` di produksi tanpa backup terverifikasi —
   rollback migrasi soft-delete/custom invoice menghapus kolomnya.
4. Bila data rusak: restore backup sebelum deploy —
   Jalankan dahulu `php8.4 artisan backup:restore <file-backup> --dry-run`
   (validasi checksum, dekripsi, tabel dan media, tanpa menimpa data/sesi).
   Uji restore pada DB dan storage terisolasi dengan versi engine yang sama.
   Pada maintenance window dan setelah izin pemilik, gunakan
   `php8.4 artisan backup:restore <file-backup>` (konfirmasi eksplisit;
   password user yang sudah ada dipertahankan).
5. Verifikasi ulang seperti langkah 10.

## Catatan jujur

- Password admin bawaan di repo publik **belum diganti** atas keputusan
  pemilik; runbook ini tidak mengubahnya. Ganti lewat menu Ganti
  Password / `.env` sebelum seed di server baru.
- 2FA dan reset password via email belum ada.
- CI tanpa signing permanen hanya membuat build uji, tidak mengunggah
  APK staf. Rilis memerlukan keystore dan SHA-256 sertifikat terverifikasi.
  APK lama dengan sertifikat berbeda tidak bisa di-update in-place;
  jangan uninstall sebelum pengujian migrasi di HP uji. Lihat flutter/README.md.

## Bukti foto struk privat (perubahan server + APK)
Sebelum deploy perubahan ini, backup database **dan** seluruh file struk lama.
Path DB `images/struk-biaya/<nama>` tetap logis; file baru disimpan di
`storage/app/private/receipts/<nama>`. Jangan symlink folder privat ke public.
Pindahkan **salinan** lama ke lokasi privat dengan nama sama dan verifikasi
ukuran/checksum; bila ada konflik atau file hilang, hentikan migrasi dan
periksa backup. Setelah aplikasi versi baru dan APK yang memakai API
terotorisasi diuji, cabut akses statis folder lama. Apache/LiteSpeed
menggunakan aturan penolakan di `public/.htaccess` dan folder legacy;
server Nginx harus menolak `/images/struk-biaya/` eksplisit. Jangan
hapus file lama sebelum backup dapat dipulihkan dan pemilik menyetujui.
Uji tanpa login URL file statis lama wajib 403/404, akses struk melalui
halaman login/API token milik TL atau pemantau wajib berhasil, TL lain 403.

## Gerbang pemulihan sebelum produksi
- Ambil backup Manifest-only dari titik waktu yang konsisten: database,
  media privat (struk, tanda tangan, promo), media publik yang dirujuk
  manifest, dan APP_KEY aman di luar repo. Periksa hasil backup terjadwal
  dan batas total media archive aplikasi 128 MiB. Jika melebihi batas,
  gunakan snapshot database + berkas privat yang konsisten, jangan
  menghapus bukti operasional agar muat archive.
- Dry-run harus menolak backup lama tanpa ketiga tabel lapangan meski
  tujuan masih kosong, memeriksa kelengkapan referensi file dan hash;
  ini bukan simulasi full DB restore. Archive pra-restore atau terjadwal yang mencatat missing_files tidak dianggap lengkap. Jadwal harian menyimpan snapshot pemulihan parsial terenkripsi jika media hilang, menandainya tidak lengkap, membuat notifikasi Admin/Owner dan keluar dengan status gagal. Cadangan parsial tidak boleh dipulihkan secara default; hanya gunakan nama archive eksplisit dan opsi --allow-incomplete setelah rekonsiliasi dan persetujuan pemilik. Gunakan backup:health untuk dry-run cadangan lengkap terbaru dalam 36 jam. Jangan hapus referensi media agar backup tampak lulus.
- Restore penuh hanya saat aplikasi berhenti menerima penulisan
  (maintenance), backup pra-restore tersedia, dan setelah latihan pada
  DB/staging storage terisolasi. Catat counts trip, penugasan, laporan,
  pengeluaran dan hashes foto. Uji login ulang (sesi/token dicabut) serta
  akses foto oleh role yang berwenang.
- File lama disalin ke staging privat dan media dipasang sebelum transaksi
  DB selesai. Jika pemasangan gagal, file yang sudah dipasang dipulihkan.
  DB dan filesystem bukan satu transaksi ACID: ketika proses mati/koneksi
  terputus saat COMMIT, jangan otomatis mencoba restore lagi. Simpan
  cadangan pra-restore serta jurnal file di folder backup privat,
  rekonsiliasi DB/berkas terlebih dahulu. Bersihkan salinan recovery
  hanya setelah hasil terverifikasi.

## Gerbang rilis keselamatan lokasi/SOS dan FCM

- Jangan merge batch keamanan hanya karena tes SQLite hijau. Wajib lulus
  CI MariaDB, tes Flutter, unit test ledger SOS native, dan build APK
  uji (bukan rilis staf) sebelum keputusan produksi.
- Auto-deploy menyalin main ke fork. Sebelum merge yang membawa skema
  sesi Sharelock/SOS dan sesi perangkat FCM, gunakan rencana deploy
  Manifest-only yang disetujui pemilik: backup DB **dan** media terverifikasi,
  staging dengan engine MariaDB yang sama, serta migrasi aditif yang
  kompatibel dengan versi kode lama. Jangan ubah domain utama.
- Token push lama tidak otomatis dipercaya setelah migrasi. Minta staf
  membuka kembali/masuk ulang aplikasi, verifikasi registrasi tiap
  perangkat dan uji push SOS generik sebelum mengandalkan alarm.
- Uji dua insiden SOS aktif bersamaan pada satu HP penerima: tangani
  yang pertama, alarm kedua harus tetap aktif; penanganan terakhir
  baru menghentikan alarm. Uji event terlambat, koneksi terputus,
  layar terkunci, izin notifikasi, GPS ditolak, dan update aplikasi
  tanpa uninstall. Jangan memicu SOS asli untuk pengujian produksi;
  gunakan lingkungan pilot dan akun uji terpisah.
- SOS / Sharelock bukan pengganti panggilan darurat. Posisi terakhir
  tanpa umur yang dapat dipercaya harus dilabeli belum terverifikasi,
  dan staf harus mengonfirmasi lokasi lewat telepon/WA.
