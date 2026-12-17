# Use case — Barokah Manifest (teks akurat)

Versi teks dari diagram use case (`use-case-barokah-manifest.png`).
Diagram gambar dibuat 17 Desember 2026; label "Import peserta
CSV/Excel" di gambar sudah tidak akurat — import hanya **CSV**
(file Excel disimpan sebagai CSV dulu). Fitur yang sengaja **tidak
ada**: QR/check-in peserta, link pendaftaran publik, guidebook/buku
panduan di dalam Manifest, log lead manual.

Aktor: **Admin** (web + APK Android, role tunggal), **Peserta** (hanya
menerima invoice/tagihan/link denah via WhatsApp, tidak login),
**Sistem** (scheduler cron: reminder H-5, backup mingguan, pruning).

## Admin — trip & peserta
- Login & ganti password; lihat/cabut token API aktif.
- Kelola trip (buat/edit/hapus ke Sampah, foto trip, template trip).
- Kelola peserta & sumber lead; catatan peserta (tanda penting).
- Import peserta CSV (preview, anti-duplikat, error per baris) dan
  export CSV/JSON manifest.
- Refund & reschedule (kursi dibebaskan, riwayat tercatat, laporan
  riwayat refund/reschedule).
- Pulihkan / hapus permanen trip & peserta dari Sampah.

## Admin — pembayaran & invoice
- Catat pembayaran DP/cicilan/pelunasan (metode, tanggal, catatan;
  idempotency agar tidak dobel), hapus catatan pembayaran.
- Dashboard invoice lunas/belum lunas/overdue (paginasi server).
- Terbitkan invoice eksplisit (GET tidak menerbitkan), kirim via WA,
  cetak/PDF; custom invoice per peserta (deskripsi, jatuh tempo,
  terms khusus) dan pengaturan invoice umum.
- Profil penanda tangan: upload/hapus gambar TTD (privat, signed URL),
  jadikan default, pilih per invoice.
- Reminder H-5 belum lunas & tagih via WA (terjadwal butuh cron).

## Admin — operasional
- Denah duduk custom 1–100 kursi, pilih kursi setelah DP, tukar/
  kosongkan/isi otomatis, bagikan link denah read-only bertoken
  (kedaluwarsa 30 hari) + teks WA.
- Notifikasi admin per-admin; lihat audit log.
- Backup database (terenkripsi `APP_KEY`) & unduh; restore via artisan.
- Laporan trip & uang masuk; laporan sumber lead.

## Admin — digital marketing (1/6/4/3)
- Pusat konten & kalender posting + KPI 20–25 konten/bulan.
- Pengingat posting hari ini/terlewat, tandai terposting.
- Bank ide & hook, jadikan konten.
- Catat total follower per platform; laporan bulanan untuk pimpinan
  (teks/PDF/CSV).
