<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\InvoiceSetting;
use App\Models\InvoiceSigner;
use App\Models\Participant;
use App\Support\ManifestRules;
use App\Support\SecureImageUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pengaturan invoice untuk aplikasi Flutter (admin saja, token Bearer). */
class InvoiceSettingController extends Controller
{
    /** GET /api/invoice-settings */
    public function show(Request $request): JsonResponse
    {
        // Owner viewing first-use defaults must not insert the singleton row.
        $existing = $request->user()->isOwner()
            ? InvoiceSetting::find(1)
            : InvoiceSetting::current();
        $setting = $existing ?? new InvoiceSetting(InvoiceSetting::defaults());

        return response()->json(['data' => $this->settingArray($setting),
            'initialized' => $existing !== null], headers: ['Cache-Control' => 'private, no-store']);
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

        $setting = InvoiceSetting::current()->updateWithAudit($data, ' lewat API');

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
        AuditLog::record('invoice.updated',
            'Invoice No. '.$participant->invoice_no.' untuk '.$participant->name.' di-custom lewat API.',
            $participant, strict: true);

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

    /**
     * PUT /api/participants/{participant}/invoice/custom
     * Custom invoice per peserta: deskripsi, jatuh tempo, terms khusus,
     * catatan internal. Field yang dikirim null/kosong = dikosongkan
     * (balik ke bawaan trip/pengaturan umum). TIDAK menerbitkan invoice.
     */
    public function updateParticipantCustomInvoice(Request $request, Participant $participant): JsonResponse
    {
        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:1000'],
            'due_date' => ['nullable', 'date_format:Y-m-d', ManifestRules::strictDate()],
            'terms' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        // Partial update: field absen dipertahankan, field dikirim
        // null/kosong dikosongkan.
        $updates = [];
        if (array_key_exists('description', $data)) {
            $updates['invoice_custom_description'] = trim((string) ($data['description'] ?? '')) ?: null;
        }
        if (array_key_exists('due_date', $data)) {
            $updates['invoice_due_date'] = $data['due_date'];
        }
        if (array_key_exists('terms', $data)) {
            $updates['invoice_custom_terms'] = trim((string) ($data['terms'] ?? '')) ?: null;
        }
        if (array_key_exists('note', $data)) {
            $updates['invoice_custom_note'] = trim((string) ($data['note'] ?? '')) ?: null;
        }
        if ($updates !== []) {
            $participant->update($updates);
        }
        AuditLog::record('invoice.custom_updated',
            'Custom invoice '.$participant->name.' diperbarui lewat API.', $participant, strict: true);
        $participant->load('trip', 'payments');

        return response()->json(['data' => [
            'participant_id' => $participant->id,
            'description' => $participant->invoice_custom_description,
            'invoice_custom_description' => $participant->invoice_custom_description,
            'due_date' => $participant->invoice_due_date?->toDateString(),
            'invoice_due_date' => $participant->invoice_due_date?->toDateString(),
            'terms' => $participant->invoice_custom_terms,
            'invoice_custom_terms' => $participant->invoice_custom_terms,
            'note' => $participant->invoice_custom_note,
            'invoice_text' => $participant->invoiceText(),
        ]]);
    }

    /** GET /api/invoice-signers — profil penanda tangan (nama + gambar TTD). */
    public function signers(): JsonResponse
    {
        // GET tidak menulis: profil default dibuat migrasi / saat
        // invoice pertama diterbitkan, bukan saat daftar dibuka.
        return response()->json(['data' => InvoiceSigner::orderByDesc('is_default')->orderBy('name')
            ->get()->map(fn (InvoiceSigner $s) => $this->signerArray($s))->values()->all()]);
    }

    /** POST /api/invoice-signers — multipart: name + signature (PNG) + is_default opsional. */
    public function storeSigner(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'signature' => SecureImageUpload::rules(2048),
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
            'Profil penanda tangan "'.$signer->name.'" ditambahkan lewat API.', $signer, strict: true);

        return response()->json(['data' => $this->signerArray($signer->fresh())], 201);
    }

    /**
     * PUT /api/invoice-signers/{signer}
     * Ganti nama dan/atau gambar TTD (validasi sama dengan web).
     * Upload file: kirim multipart POST dengan _method=PUT (PHP tidak
     * mem-parsing multipart pada PUT murni), atau PUT JSON untuk nama saja.
     */
    public function updateSigner(Request $request, InvoiceSigner $signer): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'signature' => SecureImageUpload::rules(2048),
            'remove_signature' => ['nullable', 'boolean'],
        ]);

        $oldPath = $signer->signature_path;
        if ($request->hasFile('signature')) {
            $signer->signature_path = InvoiceSigner::storeSignature($request->file('signature'));
        } elseif ($request->boolean('remove_signature')) {
            $signer->signature_path = null;
        }
        $signer->name = $data['name'];
        $signer->save();
        if ($oldPath && $oldPath !== $signer->signature_path) {
            // Setelah tersimpan; snapshot invoice lama tetap aman.
            $signer->deleteSignatureFile($oldPath);
        }
        AuditLog::record('invoice_signer.updated',
            'Profil penanda tangan "'.$signer->name.'" diperbarui lewat API.', $signer, strict: true);
        if ($signer->is_default) {
            $signer->makeDefault();
        }

        return response()->json([
            'data' => $this->signerArray($signer->fresh()),
            'message' => 'Profil penanda tangan "'.$signer->name.'" diperbarui.',
        ]);
    }

    /** POST /api/invoice-signers/{signer}/default — jadikan penanda tangan default. */
    public function makeDefaultSigner(InvoiceSigner $signer): JsonResponse
    {
        $signer->makeDefault();
        AuditLog::record('invoice_signer.default',
            '"'.$signer->name.'" dijadikan penanda tangan default invoice lewat API.', $signer, strict: true);

        return response()->json([
            'data' => $this->signerArray($signer->fresh()),
            'message' => '"'.$signer->name.'" sekarang penanda tangan default invoice baru.',
        ]);
    }

    /**
     * DELETE /api/invoice-signers/{signer}
     * Sama seperti web: file TTD upload-an dihapus, invoice lama tetap
     * menyimpan nama tercetak (signer_id jadi null); bila yang dihapus
     * default, profil default bawaan dipastikan ada lagi.
     */
    public function destroySigner(InvoiceSigner $signer): JsonResponse
    {
        $wasDefault = $signer->is_default;
        $deleted = $this->signerArray($signer);
        $signer->deleteSignatureFile();
        $signer->delete();
        AuditLog::record('invoice_signer.deleted',
            'Profil penanda tangan "'.$deleted['name'].'" dihapus lewat API.', strict: true);
        if ($wasDefault) {
            InvoiceSigner::ensureDefault();
        }

        return response()->json([
            'data' => $deleted,
            'message' => 'Profil penanda tangan "'.$deleted['name'].'" dihapus.',
        ]);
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
