<?php

namespace App\Http\Controllers;

use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\ManualInvoice;
use App\Models\Participant;
use App\Models\Trip;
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
            // Escape wildcard LIKE supaya "%" dari user tidak jadi
            // pola cocok-semua.
            $pola = '%'.addcslashes($q, '%_\\').'%';

            if ($user->isOperasional()) {
                $hasil['trips'] = Trip::query()
                    ->where(fn ($w) => $w->where('name', 'like', $pola)
                        ->orWhere('meeting_points', 'like', $pola))
                    ->orderByDesc('departure_date')
                    ->limit(20)
                    ->get();
                $hasil['participants'] = Participant::query()
                    ->with('trip')
                    ->where(fn ($w) => $w->where('name', 'like', $pola)
                        ->orWhere('whatsapp', 'like', $pola)
                        ->orWhere('invoice_no', 'like', $pola))
                    ->latest()
                    ->limit(20)
                    ->get();
                $hasil['invoices'] = ManualInvoice::query()
                    ->where(fn ($w) => $w->where('invoice_no', 'like', $pola)
                        ->orWhere('client_name', 'like', $pola)
                        ->orWhere('category', 'like', $pola))
                    ->latest()
                    ->limit(20)
                    ->get();
            } else {
                $hasil['contents'] = ContentItem::query()
                    ->where(fn ($w) => $w->where('title', 'like', $pola)
                        ->orWhere('platform', 'like', $pola)
                        ->orWhere('format', 'like', $pola)
                        ->orWhere('caption', 'like', $pola))
                    ->latest()
                    ->limit(20)
                    ->get();
                $hasil['ideas'] = ContentIdea::query()
                    ->where(fn ($w) => $w->where('title', 'like', $pola)
                        ->orWhere('category', 'like', $pola)
                        ->orWhere('description', 'like', $pola))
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
