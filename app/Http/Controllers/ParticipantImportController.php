<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Support\ParticipantImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Import peserta CSV web: preview (validasi ParticipantImport,
 * termasuk kuota & duplikat persis; WA keluarga boleh) lalu simpan.
 */
class ParticipantImportController extends Controller
{
    public const MAX_ROWS = ParticipantImport::MAX_ROWS;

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

    public function preview(Request $request, Trip $trip): View
    {
        $request->validate(['file' => ['required', 'file', 'max:5120']]);
        $rows = ParticipantImport::parseCsv($request->file('file')->getRealPath());
        if (isset($rows['error'])) {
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
        Session::put('import_rows_'.$trip->id,
            array_values(array_filter($rows, fn ($r) => empty($r['errors']))));

        return view('trips.import-preview', [
            'trip' => $trip, 'rows' => $rows, 'importErrors' => $importErrors,
        ]);
    }

    public function store(Trip $trip): RedirectResponse
    {
        $rows = array_slice(Session::pull('import_rows_'.$trip->id, []), 0, self::MAX_ROWS);
        [$count, $errors] = ParticipantImport::import($trip, $rows);
        $message = $count.' peserta berhasil diimport dari CSV.';
        if ($errors !== []) {
            $message .= ' '.count($errors).' baris dilewati (duplikat/kuota/tidak valid).';
        }

        return redirect()->route('trips.show', $trip)->with('success', $message);
    }
}
