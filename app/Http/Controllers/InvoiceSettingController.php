<?php

namespace App\Http\Controllers;

use App\Models\InvoiceSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InvoiceSettingController extends Controller
{
    public function edit(): View
    {
        return view('settings.invoice', [
            'setting' => InvoiceSetting::current(),
            'signers' => \App\Models\InvoiceSigner::orderByDesc('is_default')->orderBy('name')->get(),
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

        InvoiceSetting::current()->update($data);

        return redirect()->route('invoice-settings.edit')
            ->with('success', 'Pengaturan invoice tersimpan. Semua invoice berikutnya memakai pengaturan ini.');
    }
}
