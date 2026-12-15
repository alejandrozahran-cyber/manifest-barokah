# Manifest Barokah

Aplikasi internal Barokah Tour Indonesia untuk mencatat peserta open trip:
manifest per keberangkatan, status DP/pelunasan, sisa kursi, tagihan
WhatsApp, dan laporan untuk manajemen.

Dibuat sebagai versi sendiri dari kebutuhan yang sama dengan aplikasi
manifest peserta komersial — data peserta milik Barokah, tidak tergantung
vendor, dan fitur bisa disesuaikan dengan cara kerja admin.

## Fitur

- Daftar trip per keberangkatan + kuota kursi
- Manifest peserta: nama, nomor WhatsApp, jumlah orang, meeting point
- Status pembayaran otomatis: Belum DP / Sudah DP / Lunas
- Riwayat pembayaran per peserta (DP, cicilan, pelunasan)
- Sisa kursi, total uang masuk, dan sisa belum lunas terhitung otomatis
- Tombol tagih via WhatsApp (teks tagihan siap kirim)
- Laporan ringkas yang bisa disalin/dikirim via WhatsApp + export CSV

## Template trip yang sudah jalan

| Trip | Tanggal | Harga/orang |
| --- | --- | --- |
| Open Trip Dufan Ancol | 17 Januari 2027 | Rp345.000 |
| Open Trip Dufan Ancol | 31 Januari 2027 | Rp345.000 |
| Open Trip Bromo–Yogyakarta | 29–31 Januari 2027 | Rp1.555.000 |

Kuota kursi diisi sesuai bus sebenarnya saat trip dibuat.

## Stack

Laravel + MySQL (sesuai stack utama pengembang), tampilan mobile-first
supaya admin bisa membuka dari HP tanpa install aplikasi.

## Aturan data (penting)

- Repo ini **private**. Isinya kode, bukan data peserta.
- Data peserta asli (nama, nomor WA, pembayaran) hanya ada di database
  aplikasi yang sudah ter-deploy — tidak pernah di-commit ke repo.
- File `.env` tidak pernah di-commit; gunakan `.env.example` sebagai acuan.
- Seed/demo hanya memakai data contoh fiktif.

## Status

Fondasi repo: skema database, model domain, dan rencana fitur di `docs/`.
Scaffold Laravel penuh dibuat dengan `composer create-project laravel/laravel`
lalu file fondasi ini disalin masuk.
