<?php

namespace App\Http\Controllers;

use App\Models\IdempotencyKey;
use App\Models\TourLeaderReport;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Support\Idempotency;
use App\Support\Rupiah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Laporan trip MANDIRI tour leader (web + API Flutter).
 *
 * Inti laporan HANYA mencatat pengeluaran saat trip:
 * kepala laporan tanggal + trip apa (bebas ketik, saran
 * dari trip existing), lalu baris pengeluaran (kategori,
 * nominal, keterangan, foto struk). Tidak ada laporan
 * kegiatan/narasi, tidak ada penugasan admin. Total
 * dihitung server dari baris pengeluaran.
 *
 * Batas akses ditegakkan server:
 * - tour leader hanya melihat/mengubah/menghapus laporannya
 *   sendiri (laporan orang lain 403);
 * - Owner + Admin (Teh Syifa) melihat daftar + detail semua
 *   orang, filter tanggal/cari trip/orang;
 * - marketing (Zahran) melihat daftar/detail read-only;
 * - data lama (item biaya trip penugasan, report_id null)
 *   tetap terbaca sebagai "biaya lama" di daftar.
 */
class TourLeaderReportController extends Controller
{
    // ---------- Web ----------

    public function index(Request $request): View
    {
        $this->assertCanView($request);
        $filters = $this->filters($request);

        return view('tour-leader.reports.index', [
            'me' => $request->user(),
            'reports' => $this->reportQuery($request, $filters)
                ->with('user')
                ->withSum('expenses as total', 'amount')
                ->withCount('expenses')
                ->orderByDesc('report_date')->orderByDesc('id')
                ->paginate(30)->withQueryString(),
            'legacyExpenses' => $this->legacyQuery($request, $filters)
                ->with(['user', 'trip'])
                ->orderByDesc('expense_date')->orderByDesc('id')
                ->limit(50)->get(),
            'filters' => $filters,
            // Ringkasan total per tanggal/trip/orang untuk
            // Admin/Owner (TL: miliknya sendiri).
            'summary' => $this->reportQuery($request, $filters)
                ->with('user')
                ->withSum('expenses as total', 'amount')
                ->orderByDesc('report_date')->orderByDesc('id')
                ->limit(100)->get()
                ->groupBy(fn (TourLeaderReport $r) => $r->report_date->format('Y-m-d')
                    .'|'.$r->trip_name.'|'.$r->user_id)
                ->map(fn ($group) => [
                    'report_date' => $group->first()->report_date,
                    'trip_name' => $group->first()->trip_name,
                    'user_name' => $group->first()->user->name,
                    'total' => (int) $group->sum('total'),
                    'reports' => $group->count(),
                ])->values(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->isTourLeader(), 403,
            'Hanya tour leader yang membuat laporan trip mandiri.');

        return view('tour-leader.reports.form', [
            'me' => $request->user(),
            'report' => null,
            'tripSuggestions' => $this->tripSuggestions(),
            'prefill' => [
                'report_date' => $request->query('tanggal', now()->format('Y-m-d')),
                'trip_name' => (string) $request->query('trip', ''),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isTourLeader(), 403,
            'Hanya tour leader yang membuat laporan trip mandiri.');
        $data = $this->validatedReport($request);
        if (Idempotency::webDuplicate($request, 'tl.report.store')) {
            return redirect()->route('tour-leader-reports.index')
                ->with('error', 'Kiriman laporan yang sama sedang diproses atau sudah diterima. Periksa daftar laporan sebelum mengirim ulang.');
        }
        $report = TourLeaderReport::create($data + ['user_id' => $request->user()->id]);

        return redirect()->route('tour-leader-reports.show', $report)
            ->with('success', 'Kepala laporan dibuat. Sekarang tambahkan pengeluaran + foto struknya.');
    }

    public function show(Request $request, TourLeaderReport $report): View
    {
        $this->assertCanViewReport($request, $report);
        $report->load(['user', 'trip', 'expenses.user']);

        return view('tour-leader.reports.show', [
            'me' => $request->user(),
            'report' => $report,
            'total' => $report->total(),
            'byCategory' => $report->totalsByCategory(),
            'canEdit' => $this->canEdit($request, $report),
        ]);
    }

    public function edit(Request $request, TourLeaderReport $report): View
    {
        $this->assertCanEdit($request, $report);

        return view('tour-leader.reports.form', [
            'me' => $request->user(),
            'report' => $report,
            'tripSuggestions' => $this->tripSuggestions(),
            'prefill' => [],
        ]);
    }

    public function update(Request $request, TourLeaderReport $report): RedirectResponse
    {
        $this->assertCanEdit($request, $report);
        $report->update($this->validatedReport($request));

        return redirect()->route('tour-leader-reports.show', $report)
            ->with('success', 'Laporan tersimpan.');
    }

    public function destroy(Request $request, TourLeaderReport $report): RedirectResponse
    {
        $this->assertCanEdit($request, $report);
        $this->deleteReportWithReceipts($report);

        return redirect()->route('tour-leader-reports.index')
            ->with('success', 'Laporan dihapus.');
    }

    public function storeExpense(Request $request, TourLeaderReport $report): RedirectResponse
    {
        $this->assertCanEdit($request, $report);
        $scope = 'tl.report.expense.store.'.$report->id;
        if (Idempotency::webDuplicate($request, $scope)) {
            return redirect()->route('tour-leader-reports.show', $report)
                ->with('error', 'Kiriman pengeluaran yang sama sedang diproses atau sudah diterima. Periksa daftar pengeluaran sebelum mengirim ulang.');
        }
        try {
            $expense = $this->createExpense($request, $report);
        } catch (ValidationException $e) {
            // Explicit validation failure cannot have inserted an expense.
            Idempotency::webRelease($request, $scope);
            throw $e;
        }
        // Retain the claim on unexpected errors: the insert may already have
        // committed even if the response was not delivered.

        return back()->with('success',
            'Biaya '.$expense->category.' '.Rupiah::format($expense->amount).' tercatat.');
    }

    public function destroyExpense(
        Request $request, TourLeaderReport $report, TripExpense $expense
    ): RedirectResponse {
        $this->assertCanEdit($request, $report);
        abort_unless($expense->report_id === $report->id, 404);
        $this->deleteExpenseWithReceipt($report, $expense);

        return back()->with('success', 'Item biaya dihapus.');
    }

    // ---------- API Flutter ----------

    public function apiIndex(Request $request): JsonResponse
    {
        $this->assertCanView($request);
        $filters = $this->filters($request);
        $reports = $this->reportQuery($request, $filters)
            ->with('user')
            ->withSum('expenses as total', 'amount')
            ->withCount('expenses')
            ->orderByDesc('report_date')->orderByDesc('id')
            ->limit(100)->get();
        $legacy = $this->legacyQuery($request, $filters)
            ->with(['user', 'trip'])
            ->orderByDesc('expense_date')->orderByDesc('id')
            ->limit(50)->get();

        return response()->json([
            'data' => $reports->map(
                fn (TourLeaderReport $r) => $this->reportPayload($request, $r)
            )->values(),
            'legacy_expenses' => $legacy->map(
                fn (TripExpense $e) => $this->expensePayload($e)
            )->values(),
            'trip_suggestions' => $this->tripSuggestions(),
            'can_create' => $request->user()->isTourLeader(),
        ]);
    }

    public function apiStore(Request $request): JsonResponse
    {
        abort_unless($request->user()->isTourLeader(), 403,
            'Hanya tour leader yang membuat laporan trip mandiri.');

        return DB::transaction(function () use ($request) {
            $report = TourLeaderReport::create(
                $this->validatedReport($request)
                + ['user_id' => $request->user()->id]
            );

            return response()->json([
                'data' => $this->reportPayload($request, $report->load('user'), true),
            ], 201);
        });
    }

    public function apiSubmissionStatus(Request $request): JsonResponse
    {
        abort_unless($request->user()->isTourLeader(), 403);
        $data = $request->validate([
            'key' => ['required', 'string', 'max:128'],
            'operation' => ['required', 'in:report,expense'],
            'report_id' => ['required_if:operation,expense', 'nullable', 'integer', 'min:1'],
        ]);
        if ($data['operation'] === 'expense') {
            $report = TourLeaderReport::findOrFail($data['report_id']);
            $this->assertCanEdit($request, $report);
            $legacy = 'api:POST:api.tour-leader-reports.expenses.store';
            $path = 'api/tour-leader-reports/'.$report->id.'/expenses';
        } else {
            $legacy = 'api:POST:api.tour-leader-reports.store';
            $path = 'api/tour-leader-reports';
        }
        $scope = 'api:r:'.substr(hash('sha256', $legacy.'|'.$path), 0, 54);
        $claim = IdempotencyKey::query()
            ->where('user_id', $request->user()->id)->where('scope', $scope)
            ->where('key', trim($data['key']))->first();
        $status = ! $claim ? 'missing' : ($claim->response_status >= 200 && $claim->response_status < 300 ? 'completed' : 'pending');
        $id = null;
        if ($status === 'completed') {
            $payload = json_decode((string) $claim->response_body, true);
            $candidate = data_get($payload, 'data.id');
            if (is_int($candidate) && $candidate > 0) {
                $id = $candidate;
            }
        }

        return response()->json(['data' => ['status' => $status, 'resource_id' => $id]]);
    }

    public function apiShow(Request $request, TourLeaderReport $report): JsonResponse
    {
        $this->assertCanViewReport($request, $report);

        return response()->json([
            'data' => $this->reportPayload(
                $request, $report->load(['user', 'expenses.user']), true),
        ]);
    }

    public function apiUpdate(Request $request, TourLeaderReport $report): JsonResponse
    {
        $this->assertCanEdit($request, $report);

        return DB::transaction(function () use ($request, $report) {
            $report->update($this->validatedReport($request));

            return response()->json([
                'data' => $this->reportPayload(
                    $request, $report->fresh()->load(['user', 'expenses.user']), true),
            ]);
        });
    }

    public function apiDestroy(Request $request, TourLeaderReport $report): JsonResponse
    {
        $this->assertCanEdit($request, $report);
        $this->deleteReportWithReceipts($report);

        return response()->json(['ok' => true]);
    }

    public function apiStoreExpense(Request $request, TourLeaderReport $report): JsonResponse
    {
        $this->assertCanEdit($request, $report);
        $expense = $this->createExpense($request, $report);

        return response()->json([
            'data' => $this->expensePayload($expense->load('user')),
            'report_total' => $report->total(),
        ], 201);
    }

    public function apiUpdateExpense(
        Request $request, TourLeaderReport $report, TripExpense $expense
    ): JsonResponse {
        $this->assertCanEdit($request, $report);
        abort_unless($expense->report_id === $report->id, 404);
        $data = $this->validatedExpense($request, $report);
        unset($data['receipt']);
        $replacement = $request->hasFile('receipt')
            ? TripExpense::storeReceipt($request->file('receipt'))
            : null;
        try {
            $expense = DB::transaction(function () use ($report, $expense, $data, $replacement) {
                TourLeaderReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
                $locked = TripExpense::whereKey($expense->id)
                    ->where('report_id', $report->id)->lockForUpdate()->firstOrFail();
                $oldPath = $locked->receipt_path;
                if ($replacement !== null) {
                    $data['receipt_path'] = $replacement;
                }
                if (! $locked->update($data)) {
                    throw new \RuntimeException('Pengeluaran tidak tersimpan.');
                }
                if ($replacement !== null) {
                    DB::afterCommit(fn () => $this->discardReceiptIfUnreferenced($oldPath));
                }

                return $locked;
            });
        } catch (\Throwable $e) {
            // Never delete a replacement already referenced by a committed row.
            $this->discardReceiptIfUnreferenced($replacement);
            throw $e;
        }

        return response()->json([
            'data' => $this->expensePayload($expense->fresh()->load('user')),
            'report_total' => $report->total(),
        ]);
    }

    public function apiDestroyExpense(
        Request $request, TourLeaderReport $report, TripExpense $expense
    ): JsonResponse {
        $this->assertCanEdit($request, $report);
        abort_unless($expense->report_id === $report->id, 404);
        $this->deleteExpenseWithReceipt($report, $expense);

        return response()->json([
            'ok' => true, 'report_total' => $report->total(),
        ]);
    }

    // ---------- Inti bersama ----------

    private function assertCanView(Request $request): void
    {
        $user = $request->user();
        abort_unless(
            $user->isTourLeader() || $user->canMonitor(), 403,
            'Laporan trip hanya untuk tour leader dan pemantau lapangan.'
        );
    }

    private function assertCanViewReport(Request $request, TourLeaderReport $report): void
    {
        $this->assertCanView($request);
        $user = $request->user();
        abort_unless(
            $user->canMonitor() || $report->user_id === $user->id, 403,
            'Laporan ini milik tour leader lain.'
        );
    }

    private function canEdit(Request $request, TourLeaderReport $report): bool
    {
        $user = $request->user();

        return $user->isTourLeader() && $report->user_id === $user->id;
    }

    private function assertCanEdit(Request $request, TourLeaderReport $report): void
    {
        abort_unless($this->canEdit($request, $report), 403,
            'Hanya pemilik laporan yang bisa mengubah/menghapus laporan ini.');
    }

    /** @return array{date_from:?string, date_to:?string, q:string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return [
            'date_from' => $data['date_from'] ?? null,
            'date_to' => $data['date_to'] ?? null,
            'q' => trim((string) ($data['q'] ?? '')),
        ];
    }

    private function reportQuery(Request $request, array $filters)
    {
        $user = $request->user();

        return TourLeaderReport::query()
            ->when($user->isTourLeader(),
                fn ($q) => $q->where('user_id', $user->id))
            ->when($filters['date_from'],
                fn ($q) => $q->whereDate('report_date', '>=', $filters['date_from']))
            ->when($filters['date_to'],
                fn ($q) => $q->whereDate('report_date', '<=', $filters['date_to']))
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $like = '%'.$filters['q'].'%';
                $q->where(fn ($w) => $w
                    ->where('trip_name', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u
                        ->where('name', 'like', $like)
                        ->orWhere('username', 'like', $like)));
            });
    }

    /** Item biaya lama (trip penugasan, belum ada laporan). */
    private function legacyQuery(Request $request, array $filters)
    {
        $user = $request->user();

        return TripExpense::query()
            ->whereNull('report_id')
            ->when($user->isTourLeader(),
                fn ($q) => $q->where('user_id', $user->id))
            ->when($filters['date_from'],
                fn ($q) => $q->whereDate('expense_date', '>=', $filters['date_from']))
            ->when($filters['date_to'],
                fn ($q) => $q->whereDate('expense_date', '<=', $filters['date_to']))
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $like = '%'.$filters['q'].'%';
                $q->where(fn ($w) => $w
                    ->where('description', 'like', $like)
                    ->orWhereHas('trip', fn ($t) => $t
                        ->where('name', 'like', $like)
                        ->orWhere('destination', 'like', $like))
                    ->orWhereHas('user', fn ($u) => $u
                        ->where('name', 'like', $like)
                        ->orWhere('username', 'like', $like)));
            });
    }

    private function validatedReport(Request $request): array
    {
        $data = $request->validate([
            'report_date' => ['required', 'date'],
            'trip_name' => ['required', 'string', 'max:255'],
            'trip_id' => ['nullable', 'integer', 'exists:trips,id'],
        ], [
            'report_date.required' => 'Tanggal trip wajib diisi.',
            'trip_name.required' => 'Nama trip wajib diisi.',
        ]);

        return [
            'report_date' => $data['report_date'],
            'trip_name' => trim($data['trip_name']),
            'trip_id' => $data['trip_id'] ?? null,
        ];
    }

    private function validatedExpense(Request $request, TourLeaderReport $report): array
    {
        $data = $request->validate([
            // Tanpa kategori (keputusan Zahran): keterangan
            // bebas saja. Kolom lama diisi nilai internal
            // bila skema memaksa, tidak ditampilkan.
            'category' => ['nullable', 'string', 'max:60'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'expense_date' => ['nullable', 'date'],
            'receipt' => ['nullable', 'file', 'max:10240'],
        ]);

        return [
            'category' => filled($data['category'] ?? null) ? $data['category'] : 'Lainnya',
            'description' => trim($data['description']),
            'amount' => (int) $data['amount'],
            'expense_date' => $data['expense_date']
                ?? $report->report_date->format('Y-m-d'),
            'receipt' => $data['receipt'] ?? null,
        ];
    }

    private function createExpense(Request $request, TourLeaderReport $report): TripExpense
    {
        $data = $this->validatedExpense($request, $report);
        $expense = new TripExpense([
            'report_id' => $report->id,
            // Kaitkan ke trip existing bila laporan memilihnya;
            // total trip lama tetap memisahkan item laporan.
            'trip_id' => $report->trip_id,
            'user_id' => $request->user()->id,
            'category' => filled($data['category'] ?? null) ? $data['category'] : 'Lainnya',
            'description' => $data['description'],
            'amount' => $data['amount'],
            'expense_date' => $data['expense_date'],
        ]);
        if ($request->hasFile('receipt')) {
            $expense->receipt_path = TripExpense::storeReceipt($request->file('receipt'));
        }
        try {
            DB::transaction(function () use ($report, $expense) {
                TourLeaderReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
                if (! $expense->save()) {
                    throw new \RuntimeException('Pengeluaran tidak tersimpan.');
                }
            });
        } catch (\Throwable $e) {
            $this->discardReceiptIfUnreferenced($expense->receipt_path);
            throw $e;
        }

        return $expense;
    }

    private function deleteReportWithReceipts(TourLeaderReport $report): void
    {
        DB::transaction(function () use ($report) {
            $locked = TourLeaderReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            $paths = $locked->expenses()->lockForUpdate()->pluck('receipt_path')->all();
            if (! $locked->delete()) {
                throw new \RuntimeException('Laporan tidak terhapus.');
            }
            DB::afterCommit(function () use ($paths) {
                foreach ($paths as $path) {
                    $this->discardReceiptIfUnreferenced($path);
                }
            });
        });
    }

    private function deleteExpenseWithReceipt(TourLeaderReport $report, TripExpense $expense): void
    {
        DB::transaction(function () use ($report, $expense) {
            TourLeaderReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            $locked = TripExpense::whereKey($expense->id)
                ->where('report_id', $report->id)->lockForUpdate()->firstOrFail();
            $path = $locked->receipt_path;
            if (! $locked->delete()) {
                throw new \RuntimeException('Pengeluaran tidak terhapus.');
            }
            DB::afterCommit(fn () => $this->discardReceiptIfUnreferenced($path));
        });
    }

    /** Keep proof if commit status cannot be checked; an orphan is safer than data loss. */
    private function discardReceiptIfUnreferenced(?string $path): void
    {
        if ($path === null) {
            return;
        }
        try {
            if (! TripExpense::where('receipt_path', $path)->exists()) {
                (new TripExpense(['receipt_path' => $path]))->deleteReceiptFile();
            }
        } catch (\Throwable) {
            Log::warning('Pembersihan foto struk ditunda karena status file belum dapat dipastikan.');
        }
    }

    /**
     * Saran nama trip dari trip existing (datalist web /
     * pilihan Flutter); tour leader tetap bebas ketik.
     *
     * @return array<int, array{id:int, name:string, destination:?string, departure_date:?string}>
     */
    private function tripSuggestions(): array
    {
        return Trip::query()
            ->orderByDesc('departure_date')->limit(50)->get()
            ->map(fn (Trip $trip) => [
                'id' => $trip->id,
                'name' => $trip->name,
                'destination' => $trip->destination,
                'departure_date' => $trip->departure_date?->format('Y-m-d'),
            ])->values()->all();
    }

    private function reportPayload(
        Request $request, TourLeaderReport $report, bool $detail = false
    ): array {
        $payload = [
            'id' => $report->id,
            'user_id' => $report->user_id,
            'user_name' => $report->user?->name,
            'username' => $report->user?->username,
            'trip_id' => $report->trip_id,
            'report_date' => $report->report_date->format('Y-m-d'),
            'trip_name' => $report->trip_name,
            // Total server: withSum bila ada, selain itu hitung
            // dari item; angka dari klien tidak pernah dipakai.
            'total' => (int) ($report->getAttributes()['total'] ?? $report->total()),
            'expenses_count' => (int) ($report->expenses_count
                ?? $report->expenses()->count()),
            'can_edit' => $this->canEdit($request, $report),
            'created_at' => $report->created_at?->toIso8601String(),
            'updated_at' => $report->updated_at?->toIso8601String(),
        ];
        if ($detail) {
            $payload['expenses'] = $report->expenses
                ->map(fn (TripExpense $e) => $this->expensePayload($e))
                ->values()->all();
            $payload['by_category'] = $report->totalsByCategory();
        }

        return $payload;
    }

    private function expensePayload(TripExpense $expense): array
    {
        return [
            'id' => $expense->id,
            'report_id' => $expense->report_id,
            'trip_id' => $expense->trip_id,
            'trip_name' => $expense->trip?->name,
            'user_id' => $expense->user_id,
            'user_name' => $expense->user?->name,
            'description' => $expense->description,
            'amount' => (int) $expense->amount,
            'expense_date' => $expense->expense_date->format('Y-m-d'),
            'receipt_url' => $expense->receiptApiUrl(),
            'legacy' => $expense->report_id === null,
        ];
    }
}
