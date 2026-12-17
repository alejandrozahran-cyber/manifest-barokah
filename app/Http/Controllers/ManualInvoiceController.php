<?php

namespace App\Http\Controllers;

use App\Models\InvoiceSetting;
use App\Models\InvoiceSigner;
use App\Models\ManualInvoice;
use App\Models\Receipt;
use App\Support\Idempotency;
use App\Support\ManualInvoices;
use Illuminate\Validation\ValidationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Invoice Advance (web): buat invoice satu per satu ala
 * InvoiceTemple, bebas untuk apa saja — open trip, sewa bus,
 * gathering, study tour, event, jasa lain.
 */
class ManualInvoiceController extends Controller
{
    /** Daftar invoice buatan sendiri + ringkasan, cari/status/kategori. */
    public function index(Request $request): View
    {
        $search = $request->string('q')->toString() ?: null;
        $status = $request->string('status')->toString() ?: null;
        $category = $request->string('category')->toString() ?: null;

        $invoices = ManualInvoice::query()
            ->with('items')
            ->search($search)->status($status)->category($category)
            ->latest('invoice_date')->latest('id')
            ->paginate(50)->withQueryString();

        return view('invoices.advance.index', [
            'summary' => ManualInvoices::summary(),
            'invoices' => $invoices,
            'categories' => ManualInvoices::categories(),
            'search' => $search,
            'status' => $status,
            'category' => $category,
        ]);
    }

    public function create(Request $request): View
    {
        return view('invoices.advance.form', $this->formData($request, null));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->guarded($request, 'manual_invoice.store', function () use ($request) {
            $invoice = ManualInvoices::createFromRequest($request, '');

            return redirect()->route('invoices.advance.show', $invoice)
                ->with('success', 'Invoice Advance No. '.$invoice->invoice_no
                    .' untuk '.$invoice->client_name.' berhasil dibuat.');
        });
    }

    /** Lihat / cetak PDF (window.print) lembar invoice format Barokah. */
    public function show(ManualInvoice $manualInvoice): View
    {
        $manualInvoice->load('items');

        return view('invoices.advance.show', [
            'invoice' => $manualInvoice,
            'setting' => InvoiceSetting::current(),
        ]);
    }

    public function edit(Request $request, ManualInvoice $manualInvoice): View
    {
        $manualInvoice->load('items');

        return view('invoices.advance.form', $this->formData($request, $manualInvoice));
    }

    public function update(Request $request, ManualInvoice $manualInvoice): RedirectResponse
    {
        return $this->guarded($request, 'manual_invoice.update.'.$manualInvoice->id,
            function () use ($request, $manualInvoice) {
                $invoice = ManualInvoices::updateFromRequest($request, $manualInvoice, '');

                return redirect()->route('invoices.advance.show', $invoice)
                    ->with('success', 'Invoice Advance No. '.$invoice->invoice_no.' diperbarui.');
            });
    }

    public function destroy(ManualInvoice $manualInvoice): RedirectResponse
    {
        ManualInvoices::delete($manualInvoice, '');

        return redirect()->route('invoices.advance.index')
            ->with('success', 'Invoice Advance No. '.$manualInvoice->invoice_no
                .' untuk '.$manualInvoice->client_name.' dihapus.');
    }

    private function formData(Request $request, ?ManualInvoice $invoice): array
    {
        $setting = InvoiceSetting::current();
        $signers = InvoiceSigner::orderByDesc('is_default')->orderBy('name')->get();
        $defaultSigner = $signers->firstWhere('is_default', true) ?? $signers->first();

        // Lembar preview awal; JS menyelaraskan dengan isi form saat load.
        $inv = $invoice
            ? $invoice->sheetData($setting)
            : [
                'company_name' => $setting->company_name,
                'brand_name' => $setting->brand_name,
                'address' => $setting->address,
                'mobile' => $setting->mobile,
                'telephone' => $setting->telephone,
                'email' => $setting->email,
                'website' => $setting->website,
                'bill_to' => '',
                'category' => null,
                'invoice_no' => 'OTOMATIS',
                'invoice_date' => \App\Models\Participant::tanggalSingkat(now()),
                'due_date' => null,
                'items' => [['description' => '', 'qty' => 1, 'rate' => 0, 'amount' => 0]],
                'subtotal' => 0,
                'discount_percent' => null,
                'discount_amount' => 0,
                'tax_percent' => null,
                'tax_amount' => 0,
                'total' => 0,
                'paid' => 0,
                'paid_date' => null,
                'balance' => 0,
                'notes' => null,
                'bank_name' => $setting->bank_name,
                'bank_account_number' => $setting->bank_account_number,
                'bank_account_name' => $setting->bank_account_name,
                'terms' => $setting->termLines(),
                'signer_name' => $defaultSigner?->name ?? $setting->signer_name,
                'signature_url' => $defaultSigner?->signatureUrl(),
                'issued_by' => $request->user()?->name,
            ];

        return [
            'invoice' => $invoice,
            'setting' => $setting,
            'signers' => $signers,
            'defaultSigner' => $defaultSigner,
            'inv' => $inv,
            // Total kwitansi aktif: paid form tidak boleh di bawah ini.
            'receiptsTotal' => $invoice
                ? (int) Receipt::query()->where('manual_invoice_id', $invoice->id)->sum('amount')
                : 0,
        ];
    }

    /** Submit dobel form web (klik dua kali/refresh) diabaikan. */
    private function guarded(Request $request, string $scope, callable $action): RedirectResponse
    {
        if (Idempotency::webDuplicate($request, $scope)) {
            return back()->with('success', 'Kiriman dobel diabaikan; data sudah tercatat.');
        }
        try {
            return $action();
        } catch (ValidationException $e) {
            Idempotency::webRelease($request, $scope);
            throw $e;
        }
    }
}
