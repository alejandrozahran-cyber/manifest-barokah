<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\GuidebookController as WebGuidebookController;
use App\Models\Guidebook;
use App\Support\GuidebookNativePrint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Buku Panduan peserta untuk aplikasi Flutter (Admin/
 * operasional; owner read-only GET seperti web).
 * Validasi, upload foto, pembersihan foto yatim, HTML cetak,
 * dan DOCX memakai inti yang sama persis dengan web.
 * Ini buku panduan internal Manifest, BUKAN situs guidebook
 * publik (barokahevent.com tidak disentuh dari sini).
 *
 * GET    /api/guidebooks
 * GET    /api/guidebooks/defaults   isi bawaan + field yang bisa diedit
 * POST   /api/guidebooks            (multipart bila ada foto)
 * GET    /api/guidebooks/{id}
 * PUT    /api/guidebooks/{id}       (multipart: POST + _method=PUT)
 * DELETE /api/guidebooks/{id}
 * GET    /api/guidebooks/{id}/print HTML cetak sama persis web
 * GET    /api/guidebooks/{id}/docx  unduh DOCX
 */
class GuidebookController extends WebGuidebookController
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => [
                'guidebooks' => Guidebook::latest()->get()
                    ->map(fn (Guidebook $guidebook) => $this->guidebookPayload($guidebook))
                    ->values()->all(),
            ],
        ]);
    }

    /** Isi bawaan untuk form buat baru di aplikasi. */
    public function defaults(): JsonResponse
    {
        return response()->json([
            'data' => [
                'title' => 'Buku Panduan Perjalanan',
                'content' => Guidebook::defaultContent(),
                'editable' => Guidebook::EDITABLE,
                'min_total_seats' => Guidebook::MIN_TOTAL_SEATS,
                'max_total_seats' => Guidebook::MAX_TOTAL_SEATS,
                'default_total_seats' => Guidebook::DEFAULT_TOTAL_SEATS,
            ],
        ]);
    }

    public function show(Guidebook $guidebook): JsonResponse
    {
        return response()->json(['data' => $this->guidebookPayload($guidebook)]);
    }

    public function store(Request $request): JsonResponse
    {
        $guidebook = $this->persistGuidebook($request);

        return response()->json([
            'data' => $this->guidebookPayload($guidebook),
            'message' => 'Buku panduan tersimpan.',
        ], 201);
    }

    public function update(Request $request, Guidebook $guidebook): JsonResponse
    {
        $this->persistGuidebook($request, $guidebook);

        return response()->json([
            'data' => $this->guidebookPayload($guidebook->fresh()),
            'message' => 'Buku panduan tersimpan.',
        ]);
    }

    public function destroy(Guidebook $guidebook): JsonResponse
    {
        $id = $guidebook->id;
        $this->deleteGuidebook($guidebook);

        return response()->json([
            'data' => ['id' => $id],
            'message' => 'Buku panduan dihapus.',
        ]);
    }

    /** HTML cetak sama persis halaman cetak web. */
    public function print(Guidebook $guidebook): Response
    {
        if (request()->boolean('native')) {
            $assets = new GuidebookNativePrint;

            return response(view('guidebooks.print', [
                'guidebook' => $guidebook,
                'nativePrint' => true,
                'nativeAssets' => $assets,
            ]))->header('Content-Type', 'text/html; charset=utf-8')
                ->header('Cache-Control', 'private, no-store')
                ->header('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:");
        }

        return response(view('guidebooks.print', ['guidebook' => $guidebook]))
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    // docx() diwarisi apa adanya dari controller web (unduhan DOCX).

    private function guidebookPayload(Guidebook $guidebook): array
    {
        return [
            'id' => $guidebook->id,
            'title' => $guidebook->title,
            'content' => $guidebook->content ?? [],
            'editable' => Guidebook::EDITABLE,
            'created_at' => $guidebook->created_at?->toIso8601String(),
            'updated_at' => $guidebook->updated_at?->toIso8601String(),
        ];
    }
}
