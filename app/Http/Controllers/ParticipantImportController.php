<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Support\ParticipantImport;
use App\Support\ParticipantImportTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Import peserta Excel/CSV web: preview (validasi ParticipantImport,
 * termasuk kuota & duplikat persis; WA keluarga boleh) lalu simpan.
 */
class ParticipantImportController extends Controller
{
    public const MAX_ROWS = ParticipantImport::MAX_ROWS;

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

    public function preview(Request $request, Trip $trip): View
    {
        $request->validate(['file' => ['required', 'file', 'max:5120']]);
        $rows = ParticipantImport::parseUpload($request->file('file'));
        if (isset($rows['error'])) {
            // Preview gagal: sisa kunci lama tidak boleh bisa diimpor.
            Session::forget('import_rows_'.$trip->id);

            return view('trips.import-preview', [
                'trip' => $trip, 'rows' => [], 'importErrors' => [$rows['error']],
            ]);
        }
        $rows = ParticipantImport::validateRows($trip, $rows);
        $importErrors = [];
        foreach ($rows as $row) {
            foreach ($row['errors'] as $error) {
                $importErrors[] = 'Baris '.$row['line'].': '.$error;
            }
        }
        // Token preview per tab: dua tab preview trip sama tidak
        // saling menimpa. HANYA kunci ber-token yang disimpan;
        // kunci lama tanpa token dibersihkan supaya import tidak
        // bisa jalan ulang tanpa preview baru.
        $previewToken = Str::random(32);
        $validRows = array_values(array_filter($rows, fn ($r) => empty($r['errors'])));
        Session::forget('import_rows_'.$trip->id);
        Session::put('import_rows_'.$trip->id.'_'.$previewToken, $validRows);

        return view('trips.import-preview', [
            'trip' => $trip, 'rows' => $rows, 'importErrors' => $importErrors,
            'previewToken' => $previewToken,
        ]);
    }

    public function store(Request $request, Trip $trip): RedirectResponse
    {
        $token = $request->input('preview_token');
        $key = is_string($token) && preg_match('/^[A-Za-z0-9]{32}$/', $token) === 1
            ? 'import_rows_'.$trip->id.'_'.$token
            : null;
        try {
            // Sekali pakai: kunci token di-pull dan kunci lama selalu
            // dibersihkan, sukses maupun gagal final — impor ulang
            // wajib preview baru.
            $stored = $key !== null ? Session::pull($key) : null;
            if (! is_array($stored)) {
                return redirect()->route('trips.show', $trip)->with('error',
                    'Preview import tidak ditemukan atau sudah dipakai. Unggah Excel/CSV dan pratinjau lagi sebelum menyimpan.');
            }
            $rows = array_slice($stored, 0, self::MAX_ROWS);
            [$count, $errors] = ParticipantImport::import($trip, $rows);
        } finally {
            if ($key !== null) {
                Session::forget($key);
            }
            Session::forget('import_rows_'.$trip->id);
        }
        $message = $count.' peserta berhasil diimpor dari file.';
        if ($errors !== []) {
            $message .= ' '.count($errors).' baris dilewati (duplikat/kuota/tidak valid).';
        }

        return redirect()->route('trips.show', $trip)->with('success', $message);
    }
}
