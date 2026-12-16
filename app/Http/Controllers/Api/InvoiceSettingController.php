<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\InvoiceSetting;
use App\Models\InvoiceSigner;
use App\Models\Participant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pengaturan invoice untuk aplikasi Flutter (admin saja, token Bearer). */
class InvoiceSettingController extends Controller
{
    /** GET /api/invoice-settings */
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->settingArray(InvoiceSetting::current())]);
    }

    /** PUT /api/invoice-settings — custom kop, bank, terms, penanda tangan. */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_name' => ['sometimes', 'required', 'string', 'max:150'],
            'brand_name' => ['nullable', 'string', 'max:150'],
            'address' => ['sometimes', 'required', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:50'],
            'telephone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'string', 'max:150'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'signer_name' => ['nullable', 'string', 'max:100'],
        ]);

        $setting = InvoiceSetting::current();
        $setting->update($data);
        AuditLog::record('invoice_settings.updated',
            'Pengaturan invoice diperbarui lewat API (bank: '.($setting->bank_name ?: '-').').',
            $setting);

        return response()->json(['data' => $this->settingArray($setting->fresh())]);
    }

    /** PUT /api/participants/{participant}/invoice — custom pembuat & penanda tangan per invoice. */
    public function updateParticipantInvoice(Request $request, Participant $participant): JsonResponse
    {
        $data = $request->validate([
            'invoice_issued_by' => ['nullable', 'string', 'max:100'],
            'invoice_signer_name' => ['nullable', 'string', 'max:100'],
            'invoice_signer_id' => ['nullable', 'integer', 'exists:invoice_signers,id'],
        ]);

        $participant->load('trip', 'payments');
        $participant->issueInvoice($request->user()?->name);
        if (! empty($data['invoice_issued_by'])) {
            $participant->update(['invoice_issued_by' => $data['invoice_issued_by']]);
        }
        $participant->setInvoiceSigner(
            $data['invoice_signer_id'] ?? null,
            $data['invoice_signer_name'] ?? null
        );

        return response()->json(['data' => [
            'invoice_number' => $participant->invoice_no,
            'invoice_issued_by' => $participant->invoice_issued_by,
            'invoice_signer_name' => $participant->invoiceSigner(),
            'invoice_signer_id' => $participant->invoice_signer_id,
            'invoice_signature_url' => $participant->invoiceSignatureUrl(),
            'invoice_text' => $participant->invoiceText(),
            'invoice_link' => $participant->invoiceLink(),
        ]]);
    }

    /** GET /api/invoice-signers — profil penanda tangan (nama + gambar TTD). */
    public function signers(): JsonResponse
    {
        InvoiceSigner::ensureDefault();
        return response()->json(['data' => InvoiceSigner::orderByDesc('is_default')->orderBy('name')
            ->get()->map(fn (InvoiceSigner $s) => $this->signerArray($s))->values()->all()]);
    }

    /** POST /api/invoice-signers — multipart: name + signature (PNG) + is_default opsional. */
    public function storeSigner(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'signature' => \App\Support\SecureImageUpload::rules(2048),
            'is_default' => ['nullable', 'boolean'],
        ]);
        $signer = InvoiceSigner::create([
            'name' => $data['name'],
            'signature_path' => $request->hasFile('signature')
                ? InvoiceSigner::storeSignature($request->file('signature'))
                : null,
        ]);
        if ($request->boolean('is_default')) {
            $signer->makeDefault();
        }
        AuditLog::record('invoice_signer.created',
            'Profil penanda tangan "'.$signer->name.'" ditambahkan lewat API.', $signer);
        return response()->json(['data' => $this->signerArray($signer->fresh())], 201);
    }

    private function signerArray(InvoiceSigner $signer): array
    {
        return [
            'id' => $signer->id,
            'name' => $signer->name,
            'signature_url' => $signer->signatureUrl(),
            'is_default' => (bool) $signer->is_default,
        ];
    }

    private function settingArray(InvoiceSetting $setting): array
    {
        return $setting->only([
            'company_name', 'brand_name', 'address', 'mobile', 'telephone',
            'email', 'website', 'bank_name', 'bank_account_number',
            'bank_account_name', 'terms', 'signer_name',
        ]);
    }
}
