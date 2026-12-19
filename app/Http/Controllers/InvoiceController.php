<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InvoiceSetting;
use App\Models\InvoiceSigner;
use App\Models\Participant;
use App\Support\Idempotency;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function show(Request $request, Participant $participant): View
    {
        $participant->load('trip', 'payments');
        // GET tidak menulis: nomor invoice diterbitkan lewat tombol
        // "Terbitkan Invoice" (POST) atau saat custom disimpan (PUT).

        return view('invoices.show', [
            'participant' => $participant,
            'setting' => InvoiceSetting::current(),
            'signers' => InvoiceSigner::orderByDesc('is_default')->orderBy('name')->get(),
            // Mode pratinjau di modal manifest: hanya lembar invoice persis
            // tampilannya, tanpa tombol aksi & form custom.
            'embed' => $request->boolean('embed'),
        ]);
    }

    /** Terbitkan nomor invoice (aksi POST eksplisit). */
    public function issue(Request $request, Participant $participant): RedirectResponse
    {
        return $this->guarded($request, 'invoice.issue.'.$participant->id,
            fn () => $this->issueOnce($request, $participant));
    }

    private function issueOnce(Request $request, Participant $participant): RedirectResponse
    {
        $participant->issueInvoice($request->user()?->name);

        return redirect()->route('participants.invoice', $participant)
            ->with('success', 'Invoice diterbitkan: No. '.$participant->invoice_no
                .' oleh '.$participant->invoice_issued_by.'.');
    }

    /** Custom per invoice: ganti admin pembuat dan/atau nama penanda tangan. */
    public function update(Request $request, Participant $participant): RedirectResponse
    {
        return $this->guarded($request, 'invoice.custom.'.$participant->id,
            fn () => $this->updateOnce($request, $participant));
    }

    private function updateOnce(Request $request, Participant $participant): RedirectResponse
    {
        $data = $request->validate([
            'invoice_issued_by' => ['nullable', 'string', 'max:100'],
            'invoice_signer_name' => ['nullable', 'string', 'max:100'],
            'invoice_signer_id' => ['nullable', 'integer', 'exists:invoice_signers,id'],
        ]);

        $participant->issueInvoice($request->user()?->name);
        if (! empty($data['invoice_issued_by'])) {
            $participant->update(['invoice_issued_by' => $data['invoice_issued_by']]);
        }
        $participant->setInvoiceSigner(
            $data['invoice_signer_id'] ?? null,
            $data['invoice_signer_name'] ?? null
        );
        AuditLog::record('invoice.updated',
            'Invoice No. '.$participant->invoice_no.' untuk '.$participant->name.' di-custom.',
            $participant, strict: true);

        return redirect()->route('participants.invoice', $participant)
            ->with('success', 'Invoice ini diperbarui: dibuat oleh '.$participant->invoice_issued_by
                .', ditandatangani '.$participant->invoiceSigner().'.');
    }

    /**
     * Submit dobel form web (klik dua kali/refresh POST) diabaikan
     * lewat token _idem; token kosong tidak memblokir (form lama).
     * Mutasi/validasi gagal melepas token supaya form bisa
     * diperbaiki dan dikirim ulang. Pola ManualInvoiceController.
     */
    private function guarded(Request $request, string $scope, callable $action): RedirectResponse
    {
        if (Idempotency::webDuplicate($request, $scope)) {
            return back()->with('success', 'Kiriman dobel diabaikan; data sudah tercatat.');
        }
        try {
            return $action();
        } catch (\Throwable $e) {
            Idempotency::webRelease($request, $scope);
            throw $e;
        }
    }
}
