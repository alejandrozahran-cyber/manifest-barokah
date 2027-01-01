<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use App\Support\ParticipantImport;
use App\Support\ParticipantImportTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * POST /api/import (dukung Idempotency-Key)
 * multipart trip_id+file Excel/CSV, atau JSON {trip_id, rows:[...]}.
 * WA sama rombongan/keluarga boleh; duplikat persis, refund lama,
 * batas nama/pax, dan kuota diatur ParticipantImport.
 */
class ImportController extends Controller
{
    public const MAX_ROWS = ParticipantImport::MAX_ROWS;

    /** GET /api/trips/{trip}/import/template */
    public function template(Trip $trip, Request $request): StreamedResponse
    {
        if ($request->query('format') === 'xlsx') {
            return ParticipantImportTemplate::xlsxDownload();
        }

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['nama', 'whatsapp', 'jumlah', 'titik_kumpul', 'sumber_lead']);
            fputcsv($out, ['Contoh Nama', '081234567890', 2, 'Bundaran Sukaraja', 'Instagram']);
            fclose($out);
        }, 'template-import-peserta.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Inspect a file without writing participant or preview-session data. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'trip_id' => ['required', 'integer', Rule::exists('trips', 'id')->whereNull('deleted_at')],
            'file' => ['required', 'file', 'max:5120'],
        ]);
        $trip = Trip::findOrFail($data['trip_id']);
        $rows = ParticipantImport::parseUpload($request->file('file'));
        if (isset($rows['error'])) {
            return response()->json(['message' => $rows['error']], 422)
                ->header('Cache-Control', 'no-store, private');
        }
        $rows = ParticipantImport::validateRows($trip, $rows);
        $valid = count(array_filter($rows, fn ($row) => $row['errors'] === []));

        return response()->json([
            'data' => [
                'trip_id' => $trip->id,
                'rows' => $rows,
                'valid' => $valid,
                'invalid' => count($rows) - $valid,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): JsonResponse
    {
        return Idempotency::api($request, 'participants.import', function () use ($request) {
            $data = $request->validate([
                'trip_id' => ['required', 'integer', Rule::exists('trips', 'id')->whereNull('deleted_at')],
                'file' => ['nullable', 'file', 'max:5120'],
                'rows' => ['nullable', 'array', 'max:'.self::MAX_ROWS],
                'rows.*.name' => ['required_with:rows', 'string', 'max:'.ManifestRules::MAX_NAME],
                'rows.*.whatsapp' => ['required_with:rows', 'string', 'max:20'],
                'rows.*.pax' => ['nullable', 'integer', 'min:1', 'max:'.ManifestRules::MAX_PAX,
                    'regex:/^\d+$/'],
                'rows.*.meeting_point' => ['nullable', 'string', 'max:255'],
                'rows.*.lead_source' => ['nullable', 'string', 'max:50'],
            ]);

            if (! $request->hasFile('file') && empty($data['rows'])) {
                return response()->json([
                    'message' => 'Kirim file Excel/CSV (field "file") atau daftar peserta (field "rows").',
                ], 422);
            }

            $trip = Trip::findOrFail($data['trip_id']);
            $rows = $request->hasFile('file')
                ? ParticipantImport::parseUpload($request->file('file'))
                : collect($data['rows'])->map(fn (array $row, int $i) => [
                    'line' => $i + 1,
                    'name' => trim($row['name']),
                    'whatsapp' => trim($row['whatsapp']),
                    'pax' => (int) ($row['pax'] ?? 1),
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

            [$imported, $errors] = ParticipantImport::import($trip, $rows, ' lewat API');

            return response()->json([
                'data' => [
                    'trip_id' => $trip->id,
                    'imported' => $imported,
                    'skipped' => count($errors),
                    'errors' => $errors,
                ],
            ], 201);
        });
    }
}
