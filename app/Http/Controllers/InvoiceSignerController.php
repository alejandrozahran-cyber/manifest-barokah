<?php

namespace App\Http\Controllers;

use App\Models\InvoiceSigner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InvoiceSignerController extends Controller
{
    /** Tambah profil penanda tangan: nama + upload gambar TTD (PNG transparan disarankan). */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'signature' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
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

        return redirect()->route('invoice-settings.edit')
            ->with('success', 'Profil penanda tangan "'.$signer->name.'" tersimpan. Pilih profil ini di halaman invoice peserta.');
    }

    /** Ganti nama dan/atau gambar TTD profil yang sudah ada. */
    public function update(Request $request, InvoiceSigner $signer): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'signature' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        if ($request->hasFile('signature')) {
            $signer->deleteSignatureFile();
            $signer->signature_path = InvoiceSigner::storeSignature($request->file('signature'));
        }
        $signer->name = $data['name'];
        $signer->save();
        if ($signer->is_default) {
            $signer->makeDefault();
        }

        return redirect()->route('invoice-settings.edit')
            ->with('success', 'Profil penanda tangan "'.$signer->name.'" diperbarui.');
    }

    public function makeDefault(InvoiceSigner $signer): RedirectResponse
    {
        $signer->makeDefault();

        return redirect()->route('invoice-settings.edit')
            ->with('success', '"'.$signer->name.'" sekarang penanda tangan default invoice baru.');
    }

    public function destroy(InvoiceSigner $signer): RedirectResponse
    {
        $wasDefault = $signer->is_default;
        $name = $signer->name;
        $signer->deleteSignatureFile();
        $signer->delete(); // invoice lama: signer_id jadi null, nama tercetak tetap tersimpan
        if ($wasDefault) {
            InvoiceSigner::ensureDefault();
        }

        return redirect()->route('invoice-settings.edit')
            ->with('success', 'Profil penanda tangan "'.$name.'" dihapus.');
    }
}
