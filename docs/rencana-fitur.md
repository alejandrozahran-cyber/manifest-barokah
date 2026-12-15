# Rencana fitur — Manifest Barokah (Laravel)

Samakan dengan versi yang sudah jadi dan teruji alurnya:
buat trip dari template → tambah peserta → catat DP → lunasi →
status berubah → laporan + tagih WA.

## Halaman
1. **Daftar trip** — kartu per keberangkatan: tanggal, harga, peserta,
   sisa kursi, uang masuk. Tombol buat trip + jalan pintas template
   (Dufan 17 & 31 Jan 2027 Rp345.000; Bromo–Yogyakarta 29–31 Jan 2027
   Rp1.555.000; kuota diisi sendiri).
2. **Detail trip / manifest** — tabel peserta: nama, WA, jumlah orang,
   meeting point, tagihan, terbayar, sisa, status. Tambah/edit peserta.
3. **Catat bayar** — nominal, tanggal, metode, catatan; tombol
   "Bayar lunas sekaligus" mengisi sisa tagihan otomatis.
4. **Tagih via WA** — tautan wa.me dengan teks tagihan ter-encode
   (nama, trip, total, terbayar, sisa). Setelah lunas berubah jadi
   "Kirim bukti lunas".
5. **Laporan** — per trip: total peserta, uang masuk, belum lunas,
   sisa kursi; salin teks / kirim via WhatsApp ke manajemen; export CSV.

## Akses
- Login wajib (admin/Teh Syifa/Zahran). Tidak ada halaman publik.
- Nomor WA dan data pembayaran peserta tidak pernah tampil tanpa login
  dan tidak pernah masuk repo GitHub.

## Urutan bangun
1. Scaffold Laravel + auth bawaan
2. Migration + model (trips, participants, payments) — lihat skema
3. CRUD trip + template, CRUD peserta
4. Pembayaran + status otomatis
5. Tagih WA + laporan + CSV
6. Deploy ke hosting, uji pakai data contoh, baru input data asli
   setelah disetujui Pak Rizal
