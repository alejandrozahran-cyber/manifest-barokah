# Panduan Agen — Barokah Manifest

Panduan lengkap proyek ini ada di `AGENTS.md` — baca dan ikuti
file itu. Ringkasan yang paling kritis:

- Repo publik: jangan commit password/secret/API key, `.env`
  asli, tanda tangan pribadi (`resources/private/`), keystore,
  data peserta asli, atau backup database.
- Tidak ada password bawaan: seeder fail-closed dari env
  `ADMIN_SYIFA_PASSWORD` / `ADMIN_ZAHRAN_PASSWORD`; akun existing
  tidak ditimpa. Jangan tambahkan fallback password di mana pun.
- Data open trip asli tidak boleh dihapus; situs guidebook
  `barokahevent.com` tidak disentuh dari repo ini.
- Tidak ada QR/check-in, pendaftaran publik, guidebook di dalam
  Manifest, atau log lead manual (keputusan pemilik).
- Harga paket hanya dari Harga Vendor terverifikasi, tidak
  dikarang; total dihitung ulang di server; error ke pengguna
  ramah tanpa nama variabel env.
- Setelah clone jalankan `python3 tool/restore_invoice_images.py`
  (logo/maskot), lalu `php artisan test`. Job tes Laravel hanya
  di `test-laravel.yml`, build APK hanya di `build-apk.yml`.
- Backup sebelum deploy; jangan push/deploy tanpa persetujuan
  pemilik.
