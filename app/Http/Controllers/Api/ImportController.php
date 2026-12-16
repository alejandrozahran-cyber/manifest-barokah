<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * POST /api/import
 *
 * Dua cara kirim:
 * 1) multipart/form-data: trip_id + file CSV (kolom sama dengan template
 *    web: nama,whatsapp,jumlah,titik_kumpul,sumber_lead).
 * 2) JSON: {"trip_id": 1, "rows": [{"name": "...", "whatsapp": "...",
 *    "pax": 2, "meeting_point": "...", "lead_source": "Instagram"}]}
 *
 * Baris tidak valid / nomor WA duplikat di trip yang sama dilewati dan
 * dilaporkan di "errors"; baris valid tetap masuk (tanpa langkah preview
 * seperti web — Flutter menampilkan ringkasan hasil import ini).
 */
class ImportController extends Controller
{
    public const MAX_ROWS = 1000;

    /**
     * GET /api/trips/{trip}/import/template
     * Template CSV import peserta, isi & nama file sama persis web.
     */
    public function template(Trip $trip): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['nama', 'whatsapp', 'jumlah', 'titik_kumpul', 'sumber_lead']);
            fputcsv($out, ['Contoh Nama', '081234567890', 2, 'Bundaran Sukaraja', 'Instagram']);
            fclose($out);
        }, 'template-import-peserta.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'trip_id' => ['required', 'integer', 'exists:trips,id'],
            'file' => ['nullable', 'file', 'max:5120'],
            'rows' => ['nullable', 'array', 'max:'.self::MAX_ROWS],
            'rows.*.name' => ['required_with:rows', 'string', 'max:255'],
            'rows.*.whatsapp' => ['required_with:rows', 'string', 'max:30'],
            'rows.*.pax' => ['nullable', 'integer', 'min:1'],
            'rows.*.meeting_point' => ['nullable', 'string', 'max:255'],
            'rows.*.lead_source' => ['nullable', 'string', 'max:50'],
        ]);

        if (! $request->hasFile('file') && empty($data['rows'])) {
            return response()->json([
                'message' => 'Kirim file CSV (field "file") atau daftar peserta (field "rows").',
            ], 422);
        }

        $trip = Trip::findOrFail($data['trip_id']);
        $rows = $request->hasFile('file')
            ? $this->parseCsv($request->file('file')->getRealPath())
            : collect($data['rows'])->map(fn (array $row, int $i) => [
                'line' => $i + 1,
                'name' => trim($row['name']),
                'whatsapp' => trim($row['whatsapp']),
                'pax' => max(1, (int) ($row['pax'] ?? 1)),
                'meeting_point' => $row['meeting_point'] ?? null,
                'lead_source' => $row['lead_source'] ?? 'Lainnya',
            ])->all();

        if (isset($rows['error'])) {
            return response()->json(['message' => $rows['error']], 422);
        }

        if (count($rows) > self::MAX_ROWS) {
            return response()->json([
                'message' => 'Import melebihi batas '.self::MAX_ROWS.' baris peserta; pecah menjadi beberapa bagian.',
            ], 422);
        }

        $normalize = fn (string $number) => str_starts_with($number, '62')
            ? '0'.substr($number, 2)
            : $number;

        // Satu transaksi + kunci trip: import bersamaan tidak menggandakan
        // peserta; baris tidak valid tetap dilaporkan per baris.
        [$imported, $errors] = DB::transaction(function () use ($trip, $rows, $normalize) {
        $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
        $existing = $locked->participants()
            ->pluck('whatsapp')
            ->map(fn ($wa) => $normalize(preg_replace('/\D+/', '', $wa)))
            ->all();

        $imported = 0;
        $errors = [];
        $seen = [];
        foreach ($rows as $row) {
            $rowErrors = [];
            $digits = preg_replace('/\D+/', '', $row['whatsapp']);
            if ($row['name'] === '') {
                $rowErrors[] = 'nama kosong';
            }
            if (strlen($digits) < 9) {
                $rowErrors[] = 'nomor WhatsApp tidak valid';
            }
            $norm = $normalize($digits);
            if (in_array($norm, $existing, true) || in_array($norm, $seen, true)) {
                $rowErrors[] = 'nomor WA duplikat';
            }
            $seen[] = $norm;

            if ($rowErrors) {
                $errors[] = ['line' => $row['line'], 'name' => $row['name'], 'errors' => $rowErrors];
                continue;
            }

            $locked->participants()->create([
                'name' => $row['name'],
                'whatsapp' => $row['whatsapp'],
                'pax' => $row['pax'],
                'meeting_point' => $row['meeting_point'] ?: null,
                'lead_source' => in_array($row['lead_source'], Participant::LEAD_SOURCES, true)
                    ? $row['lead_source']
                    : 'Lainnya',
            ]);
            $imported++;
        }

        return [$imported, $errors];
        });

        return response()->json([
            'data' => [
                'trip_id' => $trip->id,
                'imported' => $imported,
                'skipped' => count($errors),
                'errors' => $errors,
            ],
        ], 201);
    }

    /** @return array<int, array>|array{error: string} */
    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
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
            ->first(fn ($v) => $v !== false);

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
            $rows[] = [
                'line' => $line,
                'name' => trim((string) ($cols[$iNama] ?? '')),
                'whatsapp' => trim((string) ($cols[$iWa] ?? '')),
                'pax' => max(1, $iJml !== false ? (int) ($cols[$iJml] ?? 1) : 1),
                'meeting_point' => $iTitik !== false ? trim((string) ($cols[$iTitik] ?? '')) : null,
                'lead_source' => $iSumber !== false ? trim((string) ($cols[$iSumber] ?? '')) : 'Lainnya',
            ];
        }
        fclose($handle);

        return $rows;
    }
}
