# Fitur Barokah Manifest — status nyata

Dokumen ini dulu rencana pembangunan; sekarang mencatat fitur yang
**sudah ada** di web admin + APK Android (17 Desember 2026), supaya
tidak ada klaim fitur yang belum dibuat.

## Sudah ada
1. **Trip & manifest peserta** — daftar trip, template trip, foto trip,
   manifest per keberangkatan, status DP/Lunas otomatis, sisa kursi,
   kuota ditegakkan, Sampah (soft-delete + pulihkan/hapus permanen).
2. **Pembayaran & invoice** — catat DP/cicilan/pelunasan (metode/
   tanggal/catatan, idempotency), dashboard invoice lunas/belum lunas/
   overdue terpaginasi, terbitkan invoice eksplisit, custom invoice
   per peserta + pengaturan umum, profil penanda tangan (TTD privat
   signed URL), tagih/kirim invoice via WA, cetak/PDF.
3. **Refund & reschedule** — kursi dibebaskan, riwayat + laporan
   riwayat, uang menyesuaikan.
4. **Denah duduk custom 1–100** — preset/custom, pilih kursi setelah
   DP, tukar/kosongkan/isi otomatis, link publik read-only bertoken
   30 hari + teks WA, cetak/PDF.
5. **Import/export** — import peserta **CSV saja** (Excel disimpan
   sebagai CSV dulu; preview + anti-duplikat + error per baris,
   maks 1.000 baris), export CSV/JSON manifest + laporan trip.
6. **Reminder & notifikasi** — reminder H-5 belum lunas per-admin
   (terjadwal 07.00, **butuh cron `schedule:run`**; juga ter-sync saat
   notifikasi dibuka), notifikasi peserta baru/pembayaran, catatan
   peserta bertanda penting.
7. **Digital marketing 1/6/4/3** — pusat konten + KPI 20–25/bulan,
   pengingat posting, bank ide & hook, catat follower per platform,
   laporan bulanan (teks/PDF/CSV).
8. **Keamanan & operasional** — login admin (rate-limit), ganti
   password, token API Flutter (lihat/cabut), audit log lengkap,
   backup terenkripsi `APP_KEY` + restore artisan, header keamanan,
   validasi upload gambar dari isi file.

## Sengaja tidak ada (keputusan Zahran)
- QR peserta & check-in hari H (ditunda/dihapus).
- Link pendaftaran publik untuk peserta.
- Guidebook/buku panduan di dalam Manifest (tetap di barokahevent.com).
- Log lead manual (sumber lead dicatat per peserta).

## Belum ada (jujur)
- 2FA dan reset password via email.
- Push notification HP saat aplikasi tertutup (butuh FCM/APNs).
- Keystore rilis Android (APK masih debug-signed, install manual).
- Password admin bawaan belum diganti (keputusan pemilik; lihat README).
