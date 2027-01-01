<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Models\InvoiceSetting;
use App\Models\ManualInvoice;
use App\Models\Participant;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Support\NativeFinancialPrint;
use Illuminate\Http\Response;

/** Read-only, authenticated printing using the same document views as the web. */
class FinancialPrintController extends Controller
{
    public function participant(Participant $participant): Response
    {
        $participant->load('trip', 'payments', 'invoiceSignerProfile');
        abort_unless($participant->trip && ! $participant->trip->trashed(), 422, 'Trip sudah dihapus. Dokumen tidak dapat dicetak.');
        abort_unless($participant->invoice_no, 422, 'Invoice belum terbit. Minta Admin menerbitkan invoice.');

        return $this->render('invoices.show', [
            'participant' => $participant,
            'setting' => $this->setting(),
            'signaturePath' => $participant->invoice_signature_path ?: $participant->invoiceSignerProfile?->signature_path,
        ]);
    }

    public function manual(ManualInvoice $manualInvoice): Response
    {
        $manualInvoice->load('items', 'signerProfile');

        return $this->render('invoices.advance.show', [
            'invoice' => $manualInvoice,
            'setting' => $this->setting(),
            'signaturePath' => $manualInvoice->signer_signature_path ?: $manualInvoice->signerProfile?->signature_path,
        ]);
    }

    public function estimate(Estimate $estimate): Response
    {
        $estimate->load('items', 'signerProfile');

        return $this->render('invoices.advance.modules.estimates.show', [
            'estimate' => $estimate,
            // Preserve the web's rule: a manual signer name does not borrow another signature.
            'signaturePath' => $estimate->signer_name ? null : $estimate->signerProfile?->signature_path,
        ]);
    }

    public function purchaseOrder(PurchaseOrder $purchaseOrder): Response
    {
        $purchaseOrder->load('items');

        return $this->render('invoices.advance.modules.purchase-orders.show', ['order' => $purchaseOrder]);
    }

    public function receipt(Receipt $receipt): Response
    {
        $receipt->load('manualInvoice');

        return $this->render('invoices.advance.modules.receipts.show', ['receipt' => $receipt]);
    }

    private function setting(): InvoiceSetting
    {
        return InvoiceSetting::find(1) ?? new InvoiceSetting(InvoiceSetting::defaults());
    }

    private function render(string $view, array $data): Response
    {
        $assets = new NativeFinancialPrint;
        $signature = $assets->signature($data['signaturePath'] ?? null);

        return response(view($view, $data + [
            'nativePrint' => true,
            'nativeLogoUri' => $assets->logo(),
            'nativeSignatureUri' => $signature,
            'nativeSignatureMissing' => ! empty($data['signaturePath']) && $signature === '',
        ]))->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Cache-Control', 'private, no-store')
            ->header('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:");
    }
}
