<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\PresentsManifest;
use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\ManualInvoice;
use App\Models\Participant;
use App\Models\Trip;
use App\Models\User;
use App\Support\LikePattern;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pencarian global satu kolom, ketat per role:
 * operasional = trip, peserta, invoice (peserta + Advance);
 * marketing = konten + bank ide saja. Data role lain tidak
 * pernah ikut ter-query, apalagi tampil.
 *
 * Dua pintu, satu query yang sama:
 * - index(): halaman /cari (fallback tanpa JavaScript).
 * - live(): JSON untuk overlay pencarian live di header —
 *   ketik langsung hasil muncul di tempat, tanpa pindah halaman.
 */
class SearchController extends Controller
{
    use PresentsManifest;

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isOperasional() || $user->isMarketing() || $user->isOwner(), 403);

        $q = trim((string) $request->query('q', ''));

        return view('search.index', [
            'q' => $q,
            'hasil' => $this->cari($user, $q, 20),
            'isOperasional' => $user->isOperasional() || $user->isOwner(),
        ]);
    }

    /**
     * Hasil live untuk overlay header. Bentuknya grup berlabel
     * (Trip/Peserta/Invoice atau Konten/Bank Ide) berisi item
     * siap klik: judul, keterangan kecil, dan URL tujuan.
     * Role tetap ketat: grup role lain tidak pernah dikirim.
     */
    public function live(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isOperasional() || $user->isMarketing() || $user->isOwner(), 403);

        if ($request->is('api/*')) {
            $request->validate(['q' => ['nullable', 'string', 'max:200']]);
        }
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['q' => $q, 'groups' => []]);
        }

        $hasil = $this->cari($user, $q, 8);
        $groups = [];

        if ($hasil['trips']->isNotEmpty()) {
            $groups[] = [
                'label' => 'Trip',
                'items' => $hasil['trips']->map(fn (Trip $trip) => [
                    'kind' => 'trip',
                    'id' => $trip->id,
                    'title' => $trip->name,
                    'subtitle' => $trip->departure_date->translatedFormat('d F Y'),
                    'url' => route('trips.show', $trip),
                ])->values(),
            ];
        }

        if ($hasil['participants']->isNotEmpty()) {
            $items = collect();
            foreach ($hasil['participants'] as $p) {
                $items->push([
                    'kind' => 'participant',
                    'id' => $p->id,
                    'title' => $p->name,
                    'subtitle' => trim(($p->trip?->name ?? '').' • '.$p->whatsapp.' • '.$p->status(), ' •'),
                    'url' => $p->trip ? route('trips.show', $p->trip) : route('search.index', ['q' => $q]),
                ]);
                if ($p->invoice_no) {
                    $items->push([
                        'kind' => 'participant-invoice',
                        'id' => $p->id,
                        'title' => 'Invoice '.$p->invoice_no,
                        'subtitle' => $p->name,
                        'url' => route('participants.invoice', $p),
                    ]);
                }
            }
            $groups[] = ['label' => 'Peserta', 'items' => $items->values()];
        }

        if ($hasil['invoices']->isNotEmpty()) {
            $groups[] = [
                'label' => 'Invoice Lanjutan',
                'items' => $hasil['invoices']->map(fn (ManualInvoice $inv) => [
                    'kind' => 'manual-invoice',
                    'id' => $inv->id,
                    'title' => $inv->invoice_no,
                    'subtitle' => trim($inv->client_name.' • '.$inv->category, ' •'),
                    'url' => route('invoices.advance.show', $inv),
                ])->values(),
            ];
        }

        if ($hasil['contents']->isNotEmpty()) {
            $groups[] = [
                'label' => 'Konten',
                'items' => $hasil['contents']->map(fn (ContentItem $c) => [
                    'kind' => 'content',
                    'id' => $c->id,
                    'title' => $c->title,
                    'subtitle' => trim($c->platform.' • '.$c->format.' • '.$c->status, ' •'),
                    'url' => route('marketing.contents.edit', $c),
                ])->values(),
            ];
        }

        if ($hasil['ideas']->isNotEmpty()) {
            $groups[] = [
                'label' => 'Bank Ide',
                'items' => $hasil['ideas']->map(fn (ContentIdea $idea) => [
                    'kind' => 'idea',
                    'id' => $idea->id,
                    'title' => $idea->title,
                    'subtitle' => $idea->category,
                    // status=semua: default Bank Ide cuma status "baru",
                    // ide yang sudah dipakai harus tetap ketemu anchor-nya.
                    'url' => route('marketing.ideas.index', ['status' => 'semua']).'#ide-'.$idea->id,
                ])->values(),
            ];
        }

        // Native clients receive only exact record IDs, not web destinations.
        if ($request->is('api/*')) {
            $groups = array_map(function ($group) {
                $group['items'] = $group['items']->map(function ($item) {
                    unset($item['url']);

                    return $item;
                });

                return $group;
            }, $groups);
        }

        return response()->json(['q' => $q, 'groups' => $groups], headers: ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Re-check the same role boundary at detail read; never trust result IDs
     * produced by a previous search or permit role changes via a crafted URL.
     */
    public function nativeDetail(Request $request, string $kind, int $id): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isOperasional() || $user->isOwner() || $user->isMarketing(), 403);
        if (in_array($kind, ['trip', 'participant', 'participant-invoice', 'manual-invoice'], true)) {
            abort_unless($user->isOperasional() || $user->isOwner(), 403);
        } elseif (in_array($kind, ['content', 'idea'], true)) {
            abort_unless($user->isMarketing(), 403);
        } else {
            abort(404);
        }

        if ($kind === 'trip') {
            $record = Trip::findOrFail($id);
            $data = $this->tripArray($record);
        } elseif (in_array($kind, ['participant', 'participant-invoice'], true)) {
            $record = Participant::query()
                ->whereHas('trip', fn ($trip) => $trip->whereNull('trips.deleted_at'))
                ->with('trip', 'payments', 'seatAssignments', 'notes')
                ->findOrFail($id);
            abort_if($kind === 'participant-invoice' && ! $record->invoice_no, 404);
            $data = $this->participantArray($record);
            $data['trip_name'] = $record->trip->name;
            $data['departure_date'] = $record->trip->departure_date->toDateString();
        } elseif ($kind === 'manual-invoice') {
            $data = ManualInvoice::findOrFail($id)->toApiArray();
        } elseif ($kind === 'content') {
            $data = ContentItem::findOrFail($id)->toApiArray();
        } else {
            $data = ContentIdea::findOrFail($id)->toApiArray();
        }

        return response()->json(['kind' => $kind, 'data' => $data], headers: ['Cache-Control' => 'private, no-store']);
    }

    /** Query bersama halaman /cari dan overlay live. */
    private function cari(User $user, string $q, int $limit): array
    {
        $hasil = [
            'trips' => collect(),
            'participants' => collect(),
            'invoices' => collect(),
            'contents' => collect(),
            'ideas' => collect(),
        ];

        if (mb_strlen($q) < 2) {
            return $hasil;
        }

        // LikePattern: wildcard LIKE dari user (%, _) jadi
        // karakter biasa + klausa ESCAPE eksplisit (sama di
        // MySQL & SQLite), grup OR terkurung aman.
        if ($user->isOperasional() || $user->isOwner()) {
            $hasil['trips'] = LikePattern::search(Trip::query(),
                ['name', 'meeting_points'], $q)
                ->orderByDesc('departure_date')
                ->limit($limit)
                ->get();
            // Peserta yang trip-nya di Sampah (soft-deleted)
            // tidak ditampilkan: link trip-nya 404. whereHas
            // perlu filter eksplisit karena Participant::trip() memakai withTrashed().
            $hasil['participants'] = LikePattern::search(
                Participant::query()->with('trip')->whereHas('trip', fn ($trip) => $trip->whereNull('trips.deleted_at')),
                ['name', 'whatsapp', 'invoice_no'], $q)
                ->latest()
                ->limit($limit)
                ->get();
            $hasil['invoices'] = LikePattern::search(ManualInvoice::query(),
                ['invoice_no', 'client_name', 'category'], $q)
                ->latest()
                ->limit($limit)
                ->get();
        } else {
            $hasil['contents'] = LikePattern::search(ContentItem::query(),
                ['title', 'platform', 'format', 'caption'], $q)
                ->latest()
                ->limit($limit)
                ->get();
            $hasil['ideas'] = LikePattern::search(ContentIdea::query(),
                ['title', 'category', 'description'], $q)
                ->latest()
                ->limit($limit)
                ->get();
        }

        return $hasil;
    }
}
