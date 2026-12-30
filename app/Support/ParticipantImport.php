<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\Trip;
use Illuminate\Support\Facades\DB;

/**
 * Import peserta CSV/JSON yang sama untuk web + API.
 * Aturan: nomor WA sama untuk rombongan/keluarga BOLEH (nama beda),
 * duplikat persis (nama + WA sama, peserta aktif) dilewati, peserta
 * refund lama tidak memblokir daftar ulang, nama maks 150, pax
 * 1-100, kuota kursi ditegakkan kumulatif, tercatat di audit log,
 * tanpa notifikasi per peserta (cukup ringkasan import).
 */
class ParticipantImport
{
    public const MAX_ROWS = 1000;

    /** Parse CSV template (nama,whatsapp,jumlah,titik_kumpul,sumber_lead). */
    public static function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return ['error' => 'File CSV tidak bisa dibaca.'];
        }
        $first = fgets($handle);
        rewind($handle);
        $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
        $header = fgetcsv($handle, 0, $delimiter);
        $header = array_map(
            fn ($h) => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $h))),
            $header ?: []
        );
        $idx = fn (array $names) => collect($names)
            ->map(fn ($n) => array_search($n, $header, true))
            ->first(fn ($v) => $v !== false) ?? false;

        $iNama = $idx(['nama', 'name']);
        $iWa = $idx(['whatsapp', 'wa', 'no_whatsapp', 'nomor_wa']);
        if ($iNama === false || $iWa === false) {
            fclose($handle);

            return ['error' => 'Header CSV wajib berisi kolom nama dan whatsapp. Unduh template untuk contoh.'];
        }
        $iJml = $idx(['jumlah', 'pax', 'jumlah_orang']);
        $iTitik = $idx(['titik_kumpul', 'meeting_point', 'titik kumpul']);
        $iSumber = $idx(['sumber_lead', 'sumber', 'lead_source']);

        $rows = [];
        $line = 1;
        while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            if (count(array_filter($cols, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                fclose($handle);

                return ['error' => 'File melebihi batas '.self::MAX_ROWS.' baris peserta; pecah menjadi beberapa bagian.'];
            }
            $paxRaw = $iJml !== false ? trim((string) ($cols[$iJml] ?? '')) : '';
            $rows[] = [
                'line' => $line,
                'name' => trim((string) ($cols[$iNama] ?? '')),
                'whatsapp' => trim((string) ($cols[$iWa] ?? '')),
                // Pax mentah dipertahankan apa adanya: 2.9 / 2e1 /
                // +2 ditolak per baris di validateRows, TIDAK
                // dipotong diam-diam jadi 2. Kosong = 1 orang.
                'pax' => $paxRaw === '' ? 1 : $paxRaw,
                'meeting_point' => $iTitik !== false ? (trim((string) ($cols[$iTitik] ?? '')) ?: null) : null,
                'lead_source' => $iSumber !== false ? trim((string) ($cols[$iSumber] ?? '')) : 'Lainnya',
            ];
        }
        fclose($handle);

        return $rows;
    }

    /**
     * Validasi baris terhadap trip: tambahkan 'errors' per baris.
     * Kuota dihitung kumulatif dari kursi terpakai + baris valid
     * sebelumnya dalam file yang sama.
     */
    public static function validateRows(Trip $trip, array $rows): array
    {
        $existing = Participant::query()
            ->where('trip_id', $trip->id)
            ->where(fn ($q) => $q->whereNull('booking_status')->orWhere('booking_status', '!=', 'refund'))
            ->get(['name', 'whatsapp'])
            ->map(fn ($p) => self::duplicateKey($p->name, $p->whatsapp))
            ->all();
        $quota = (int) $trip->seat_quota;
        $taken = ManifestRules::seatsTaken($trip->id);
        $seen = [];

        foreach ($rows as &$row) {
            $errors = [];
            $name = trim((string) ($row['name'] ?? ''));
            $whatsapp = trim((string) ($row['whatsapp'] ?? ''));
            $paxRaw = $row['pax'] ?? 1;
            $paxValid = is_int($paxRaw)
                || (is_string($paxRaw) && preg_match('/^\d+$/', trim($paxRaw)) === 1);
            $pax = $paxValid ? (int) $paxRaw : 0;
            if (strcasecmp($name, 'Contoh Nama') === 0
                && preg_replace('/\D/', '', $whatsapp) === '081234567890') {
                $errors[] = 'baris contoh template, dilewati (hapus dari file sebelum impor)';
            }
            if ($name === '') {
                $errors[] = 'nama kosong';
            } elseif (mb_strlen($name) > ManifestRules::MAX_NAME) {
                $errors[] = 'nama melebihi '.ManifestRules::MAX_NAME.' karakter';
            }
            if (! ManifestRules::whatsappValid($whatsapp)) {
                $errors[] = 'nomor WhatsApp tidak valid';
            }
            if (! $paxValid) {
                $errors[] = 'jumlah orang harus bilangan bulat (desimal/notasi ilmiah tidak diterima)';
            } elseif ($pax < 1 || $pax > ManifestRules::MAX_PAX) {
                $errors[] = 'jumlah orang harus 1-'.ManifestRules::MAX_PAX;
            }
            $meetingPoint = isset($row['meeting_point'])
                ? trim((string) $row['meeting_point']) : '';
            if (mb_strlen($meetingPoint) > 255) {
                $errors[] = 'titik kumpul melebihi 255 karakter';
            }
            $key = self::duplicateKey($name, $whatsapp);
            if ($name !== '' && ManifestRules::whatsappValid($whatsapp)) {
                if (in_array($key, $existing, true)) {
                    $errors[] = 'peserta yang sama (nama + nomor WA) sudah ada di trip ini (duplikat)';
                } elseif (in_array($key, $seen, true)) {
                    $errors[] = 'peserta yang sama (nama + nomor WA) duplikat di file ini';
                }
            }
            if ($errors === [] && $quota > 0 && $taken + $pax > $quota) {
                $errors[] = 'kuota kursi penuh (terpakai '.$taken.' dari '.$quota.')';
            }
            if ($errors === []) {
                // Hanya baris VALID yang memblokir baris berikutnya
                // sebagai duplikat; baris invalid tidak menghalangi
                // baris valid dengan nama+WA sama.
                $seen[] = $key;
                $taken += $pax;
            }
            $row['name'] = $name;
            $row['whatsapp'] = $whatsapp;
            $row['pax'] = $pax;
            $row['meeting_point'] = isset($row['meeting_point']) && trim((string) $row['meeting_point']) !== ''
                ? trim((string) $row['meeting_point']) : null;
            $kunciSumber = preg_replace('/[\s_-]/', '', strtolower(trim((string) ($row['lead_source'] ?? ''))));
            $row['lead_source'] = match ($kunciSumber) {
                'instagram', 'ig' => 'Instagram',
                'tiktok', 'tt' => 'TikTok',
                'facebook', 'fb' => 'Facebook',
                'whatsapp', 'wa' => 'WhatsApp',
                default => 'Lainnya',
            };
            $row['errors'] = $errors;
        }
        unset($row);

        return $rows;
    }

    private static function duplicateKey(string $name, string $whatsapp): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)))
            .'|'.ManifestRules::normalizeWhatsapp($whatsapp);
    }

    /**
     * Import baris valid dalam satu transaksi + kunci trip.
     * Mengembalikan [jumlah masuk, daftar error per baris].
     */
    public static function import(Trip $trip, array $rows, string $via = ''): array
    {
        return DB::transaction(function () use ($trip, $rows, $via) {
            $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $validated = self::validateRows($locked, $rows);
            $imported = 0;
            $errors = [];
            AdminNotification::$suppress = true;
            try {
                foreach ($validated as $row) {
                    if (! empty($row['errors'])) {
                        $errors[] = ['line' => $row['line'], 'name' => $row['name'], 'errors' => $row['errors']];

                        continue;
                    }
                    $locked->participants()->create([
                        'name' => $row['name'],
                        'whatsapp' => $row['whatsapp'],
                        'pax' => $row['pax'],
                        'meeting_point' => $row['meeting_point'],
                        'lead_source' => $row['lead_source'],
                    ]);
                    $imported++;
                }
            } finally {
                AdminNotification::$suppress = false;
            }
            AuditLog::record('participants.imported',
                'Import peserta ke trip "'.$locked->name.'"'.$via.': '.$imported
                .' masuk, '.count($errors).' dilewati.', $locked,
                details: ['imported' => $imported, 'skipped' => count($errors)],
                strict: true);

            return [$imported, $errors];
        });
    }
}
