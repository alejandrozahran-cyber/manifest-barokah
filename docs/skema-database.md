# Skema database — Barokah Manifest

Tiga tabel inti. Status pembayaran dan sisa kursi **tidak disimpan**,
selalu dihitung dari data pembayaran supaya tidak pernah basi.

## trips
- `id`
- `name` — contoh: Open Trip Dufan Ancol
- `departure_date` (date)
- `price_per_person` (unsigned bigint, rupiah)
- `seat_quota` (unsigned int) — diisi sesuai bus sebenarnya
- `meeting_points` (text, nullable)
- `notes` (text, nullable)
- timestamps

## participants
- `id`
- `trip_id` → trips, cascade delete
- `name`
- `whatsapp` — simpan format lokal, normalisasi ke 62 saat membuat tautan wa.me
- `pax` (unsigned int, default 1)
- `meeting_point` (nullable)
- timestamps

Total tagihan peserta = `trip.price_per_person × pax`.

## payments
- `id`
- `participant_id` → participants, cascade delete
- `amount` (unsigned bigint, rupiah)
- `paid_at` (date)
- `method` (nullable) — transfer/tunai/dll, teks bebas
- `note` (nullable)
- timestamps

## Hitungan turunan
- Terbayar peserta = SUM(payments.amount)
- Status: terbayar = 0 → Belum DP; 0 < terbayar < tagihan → Sudah DP;
  terbayar ≥ tagihan → Lunas
- Sisa tagihan = tagihan − terbayar
- Kursi terisi trip = SUM(participants.pax); sisa kursi = kuota − terisi
- Uang masuk trip = SUM semua payments peserta trip itu
- Belum lunas trip = SUM sisa tagihan semua peserta
