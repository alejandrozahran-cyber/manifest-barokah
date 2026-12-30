<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InvoiceSigner;
use App\Support\Idempotency;
use App\Support\SecureImageUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InvoiceSignerController extends Controller
{
    /** Tambah profil penanda tangan: nama + upload gambar TTD (PNG transparan disarankan). */
    public function store(Request $request): RedirectResponse
    {
        return $this->guarded($request, 'invoice_signer.store',
            fn () => $this->storeOnce($request));
    }

    private function storeOnce(Request $request): RedirectResponse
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
            'Profil penanda tangan "'.$signer->name.'" ditambahkan.', $signer, strict: true);

        return redirect()->route('invoice-settings.edit')
            ->with('success', 'Profil penanda tangan "'.$signer->name.'" tersimpan. Pilih profil ini di halaman invoice peserta.');
    }

    /** Ganti nama dan/atau gambar TTD profil yang sudah ada. */
    public function update(Request $request, InvoiceSigner $signer): RedirectResponse
    {
        return $this->guarded($request, 'invoice_signer.update.'.$signer->id,
            fn () => $this->updateOnce($request, $signer));
    }

    private function updateOnce(Request $request, InvoiceSigner $signer): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'signature' => SecureImageUpload::rules(2048),
        ]);

        $oldPath = $signer->signature_path;
        if ($request->hasFile('signature')) {
            // Simpan baru dulu; file lama dihapus setelah tersimpan
            // (dan hanya bila tidak dirujuk snapshot invoice lama).
            $signer->signature_path = InvoiceSigner::storeSignature($request->file('signature'));
        }
        $signer->name = $data['name'];
        $signer->save();
        if ($oldPath && $oldPath !== $signer->signature_path) {
            $signer->deleteSignatureFile($oldPath);
        }
        AuditLog::record('invoice_signer.updated',
            'Profil penanda tangan "'.$signer->name.'" diperbarui.', $signer, strict: true);
        if ($signer->is_default) {
            $signer->makeDefault();
        }

        return redirect()->route('invoice-settings.edit')
            ->with('success', 'Profil penanda tangan "'.$signer->name.'" diperbarui.');
    }

    /** Sajikan file TTD privat (route ini dilindungi URL bertanda tangan). */
    public function signatureFile(Request $request, InvoiceSigner $signer): BinaryFileResponse
    {
        // Snapshot invoice lama: path dari signed URL (tanda tangan
        // URL menjamin tidak diubah klien), tetap whitelist folder.
        $snapshot = $request->query('snapshot');
        if (is_string($snapshot) && $snapshot !== '') {
            abort_unless(
                str_starts_with($snapshot, 'private/signatures/')
                || str_starts_with($snapshot, 'private-default/')
                || str_starts_with($snapshot, 'images/signatures/'),
                404);
            $probe = new InvoiceSigner(['signature_path' => $snapshot]);
            $file = $probe->privateSignatureFile();
        } else {
            $file = $signer->privateSignatureFile();
        }
        abort_unless($file && is_file($file), 404);

        return response()->file($file, [
            'Content-Type' => mime_content_type($file) ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /** Sajikan snapshot TTD invoice lama (profil mungkin sudah dihapus). */
    public function signatureSnapshotFile(Request $request): BinaryFileResponse
    {
        $snapshot = $request->query('snapshot');
        abort_unless(is_string($snapshot) && (
            str_starts_with($snapshot, 'private/signatures/')
            || str_starts_with($snapshot, 'private-default/')
            || str_starts_with($snapshot, 'images/signatures/')), 404);
        $probe = new InvoiceSigner(['signature_path' => $snapshot]);
        $file = $probe->privateSignatureFile();
        abort_unless($file && is_file($file), 404);

        return response()->file($file, [
            'Content-Type' => mime_content_type($file) ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function makeDefault(Request $request, InvoiceSigner $signer): RedirectResponse
    {
        return $this->guarded($request, 'invoice_signer.default.'.$signer->id,
            fn () => $this->makeDefaultOnce($signer));
    }

    private function makeDefaultOnce(InvoiceSigner $signer): RedirectResponse
    {
        $signer->makeDefault();
        AuditLog::record('invoice_signer.default',
            '"'.$signer->name.'" dijadikan penanda tangan default invoice.', $signer, strict: true);

        return redirect()->route('invoice-settings.edit')
            ->with('success', '"'.$signer->name.'" sekarang penanda tangan default invoice baru.');
    }

    public function destroy(Request $request, InvoiceSigner $signer): RedirectResponse
    {
        return $this->guarded($request, 'invoice_signer.destroy.'.$signer->id,
            fn () => $this->destroyOnce($signer));
    }

    private function destroyOnce(InvoiceSigner $signer): RedirectResponse
    {
        $wasDefault = $signer->is_default;
        $name = $signer->name;
        $signer->deleteSignatureFile();
        $signer->delete(); // invoice lama: signer_id jadi null, nama tercetak tetap tersimpan
        AuditLog::record('invoice_signer.deleted',
            'Profil penanda tangan "'.$name.'" dihapus.', strict: true);
        if ($wasDefault) {
            InvoiceSigner::ensureDefault();
        }

        return redirect()->route('invoice-settings.edit')
            ->with('success', 'Profil penanda tangan "'.$name.'" dihapus.');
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
