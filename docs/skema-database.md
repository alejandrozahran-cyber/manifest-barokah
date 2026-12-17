# Skema database — Barokah Manifest

Berdasarkan migrasi Laravel di `database/migrations/` (17 Desember 2026,
termasuk perbaikan audit + rekonsiliasi API Flutter). Status pembayaran
dan sisa kursi **tidak disimpan**, selalu dihitung dari pembayaran
supaya tidak pernah basi. Diagram gambar: `erd-barokah-manifest.png`
(belum memuat `idempotency_keys`, `marketing_follower_snapshots`,
kolom soft-delete/custom invoice, dan `admin_notifications.user_id` —
daftar di bawah ini yang akurat).

## Tabel inti
- `users` — admin (username unik, name, email, password hash). Role
  tunggal: Admin.
- `trips` — name, departure_date, price_per_person, seat_quota,
  meeting_points, notes, photo_path, deleted_at (soft-delete/Sampah).
- `participants` — trip_id FK, name, whatsapp, pax, meeting_point,
  lead_source, booking_status (aktif/refund), refund_amount,
  refunded_at, refund_note, invoice_no (unik, 11 digit acak),
  invoice_issued_at/by, invoice_signer_id FK + invoice_signer_name,
  invoice_price_per_person (snapshot harga saat invoice terbit),
  invoice_custom_description / invoice_custom_terms / invoice_due_date /
  invoice_custom_note (custom invoice per peserta), deleted_at.
  Kolom lama `qr_token`/`checked_in_at` masih ada di database lama
  tetapi tidak dipakai kode (QR/check-in dihapus/ditunda).
- `payments` — participant_id FK, amount, paid_at, method, note.
- `participant_histories` — participant_id FK, type (refund/reschedule),
  from_trip_id FK, to_trip_id FK, amount, note.
- `participant_notes` — participant_id FK, body, is_important, author_name.

## Denah duduk
- `seat_maps` — trip_id FK unik, preset, total_seats (1–100),
  seats_left/right, back_row_seats, judul/fasilitas/label custom,
  share_token + share_expires_at (link publik read-only 30 hari).
- `seat_assignments` — seat_map_id FK, participant_id FK (nullable),
  seat_number, label, occupant_name, color.

## Invoice
- `invoice_settings` — kop perusahaan/brand, alamat, kontak, bank +
  nomor rekening + atas nama, terms, signer_name.
- `invoice_signers` — name, signature_path (privat:
  `private/signatures/...` atau `private-default/...`, disajikan via
  signed URL), is_default.

## Digital marketing
- `content_items` — content_idea_id FK, title, platform, format,
  idea/script/caption, status, scheduled_at/posted_at, post_url,
  views/likes/comments/shares/saves/new_followers, notes.
- `content_ideas` — title, type (ide/hook/audio), category,
  description, audio_name, source_url, status.
- `marketing_monthly_stats` — month `YYYY-MM` unik, new_followers,
  total_followers, notes (total bulanan manual).
- `marketing_follower_snapshots` — platform + recorded_at unik,
  followers (total follower per platform per tanggal).

## Sistem
- `api_tokens` — user_id FK, token_hash unik (SHA-256), expires_at,
  last_used_at. Token Bearer aplikasi Flutter.
- `audit_logs` — user_id FK, user_name, action, subject_type/id,
  summary, created_at (retensi 365 hari).
- `admin_notifications` — user_id FK (per-admin), trip_id FK,
  participant_id FK, type, title/body, url, read_at.
- `idempotency_keys` — user_id FK, scope, key, request_hash,
  response_status/body; unik (user_id, scope, key). Mencegah
  pembayaran/import dobel saat kiriman diulang.
- Tabel bawaan Laravel: `sessions`, `cache`, `cache_locks`, `jobs`,
  `job_batches`, `failed_jobs`, `password_reset_tokens`
  (reset password via email belum dipakai aplikasi).

## Relasi
users 1—N api_tokens/audit_logs/admin_notifications/idempotency_keys ·
trips 1—N participants/admin_notifications · trips 1—1 seat_maps ·
participants 1—N payments/participant_histories/participant_notes/
seat_assignments/admin_notifications · seat_maps 1—N seat_assignments ·
invoice_signers 1—N participants · content_ideas 1—N content_items.

## Hitungan turunan
- Tagihan peserta = harga per orang (snapshot invoice bila sudah
  terbit, selain itu harga trip) × pax.
- Status: terbayar 0 → Belum DP; sebagian → Sudah DP; penuh → Lunas;
  booking_status refund → Refund (kursi dibebaskan).
- Kursi terisi = SUM(pax peserta aktif non-refund, di luar Sampah).
- Uang masuk = SUM(payments) − SUM(refund_amount).
