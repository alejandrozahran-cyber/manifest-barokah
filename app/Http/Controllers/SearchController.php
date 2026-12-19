<?php

namespace App\Http\Controllers;

use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\ManualInvoice;
use App\Models\Participant;
use App\Models\Trip;
use App\Support\LikePattern;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pencarian global satu kolom, ketat per role:
 * operasional = trip, peserta, invoice (peserta + Advance);
 * marketing = konten + bank ide saja. Data role lain tidak
 * pernah ikut ter-query, apalagi tampil.
 */
class SearchController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isOperasional() || $user->isMarketing(), 403);

        $q = trim((string) $request->query('q', ''));
        $hasil = [
            'trips' => collect(),
            'participants' => collect(),
            'invoices' => collect(),
            'contents' => collect(),
            'ideas' => collect(),
        ];

        if (mb_strlen($q) >= 2) {
            // LikePattern: wildcard LIKE dari user (%, _) jadi
            // karakter biasa + klausa ESCAPE eksplisit (sama di
            // MySQL & SQLite), grup OR terkurung aman.
            if ($user->isOperasional()) {
                $hasil['trips'] = LikePattern::search(Trip::query(),
                        ['name', 'meeting_points'], $q)
                    ->orderByDesc('departure_date')
                    ->limit(20)
                    ->get();
                // Peserta yang trip-nya di Sampah (soft-deleted)
                // tidak ditampilkan: link trip-nya 404. whereHas
                // menghormati scope SoftDeletes relasi trip.
                $hasil['participants'] = LikePattern::search(
                        Participant::query()->with('trip')->whereHas('trip'),
                        ['name', 'whatsapp', 'invoice_no'], $q)
                    ->latest()
                    ->limit(20)
                    ->get();
                $hasil['invoices'] = LikePattern::search(ManualInvoice::query(),
                        ['invoice_no', 'client_name', 'category'], $q)
                    ->latest()
                    ->limit(20)
                    ->get();
            } else {
                $hasil['contents'] = LikePattern::search(ContentItem::query(),
                        ['title', 'platform', 'format', 'caption'], $q)
                    ->latest()
                    ->limit(20)
                    ->get();
                $hasil['ideas'] = LikePattern::search(ContentIdea::query(),
                        ['title', 'category', 'description'], $q)
                    ->latest()
                    ->limit(20)
                    ->get();
            }
        }

        return view('search.index', [
            'q' => $q,
            'hasil' => $hasil,
            'isOperasional' => $user->isOperasional(),
        ]);
    }
}
