<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InvoiceSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InvoiceSettingController extends Controller
{
    public function edit(): View
    {
        $setting = InvoiceSetting::current();
        $signers = \App\Models\InvoiceSigner::orderByDesc('is_default')->orderBy('name')->get();
        $defaultSigner = $signers->firstWhere('is_default', true) ?? $signers->first();

        return view('settings.invoice', [
            'setting' => $setting,
            'signers' => $signers,
            // Contoh invoice untuk preview LIVE di samping form edit:
            // berubah langsung mengikuti editan sebelum disimpan.
            'previewInv' => [
                'company_name' => $setting->company_name,
                'brand_name' => $setting->brand_name,
                'address' => $setting->address,
                'mobile' => $setting->mobile,
                'telephone' => $setting->telephone,
                'email' => $setting->email,
                'website' => $setting->website,
                'bill_to' => 'Open Trip Dufan Ancol (3 pax) an Contoh Peserta',
                'invoice_no' => '01100502028',
                'invoice_date' => now()->translatedFormat('d-M-Y'),
                'description' => 'Open Trip Dufan Ancol (17 Januari 2027)',
                'qty' => 3,
                'rate' => 345000,
                'total' => 1035000,
                'paid' => 500000,
                'paid_date' => now()->translatedFormat('d-M-Y'),
                'balance' => 535000,
                'bank_name' => $setting->bank_name,
                'bank_account_number' => $setting->bank_account_number,
                'bank_account_name' => $setting->bank_account_name,
                'terms' => $setting->termLines(),
                'signer_name' => $defaultSigner?->name ?? $setting->signer_name,
                'signature_url' => $defaultSigner?->signatureUrl(),
                'issued_by' => auth()->user()?->name,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'brand_name' => ['nullable', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:255'],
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
        // Ringkasan tanpa nomor rekening penuh.
        AuditLog::record('invoice_settings.updated',
            'Pengaturan invoice diperbarui (bank: '.($data['bank_name'] ?? $setting->bank_name ?: '-').').',
            $setting);

        return redirect()->route('invoice-settings.edit')
            ->with('success', 'Pengaturan invoice tersimpan. Semua invoice berikutnya memakai pengaturan ini.');
    }
}
