<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Profil penanda tangan invoice (nama + gambar TTD), bisa di-custom admin:
 * upload PNG transparan tanda tangan sendiri, simpan sebagai profil
 * (mis. Syifa Indah, admin lain), lalu dipilih saat menerbitkan invoice.
 */
class InvoiceSigner extends Model
{
    protected $fillable = ['name', 'signature_path', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];

    /** Profil default bawaan: Syifa Indah + TTD dari contoh invoice asli. */
    public static function ensureDefault(): static
    {
        $default = static::where('is_default', true)->first();
        if ($default) {
            return $default;
        }
        $syifa = static::firstOrCreate(
            ['name' => 'Syifa Indah'],
            ['signature_path' => 'images/tanda-tangan-syifa.jpg']
        );
        $syifa->update(['is_default' => true]);
        return $syifa;
    }

    public static function defaultSigner(): static
    {
        return static::ensureDefault();
    }

    public function makeDefault(): void
    {
        static::where('id', '!=', $this->id)->update(['is_default' => false]);
        $this->update(['is_default' => true]);
        // Nama penanda tangan default di pengaturan invoice ikut profil ini.
        InvoiceSetting::current()->update(['signer_name' => $this->name]);
    }

    public function signatureUrl(): ?string
    {
        return $this->signature_path ? asset($this->signature_path) : null;
    }

    /** Simpan upload gambar TTD ke public/images/signatures/, kembalikan path relatif. */
    public static function storeSignature(UploadedFile $file): string
    {
        $dir = public_path('images/signatures');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $name = Str::uuid().'.'.strtolower($file->getClientOriginalExtension() ?: 'png');
        $file->move($dir, $name);
        return 'images/signatures/'.$name;
    }

    /** Hapus file TTD upload-an (file bawaan Syifa tidak dihapus). */
    public function deleteSignatureFile(): void
    {
        if ($this->signature_path && str_starts_with($this->signature_path, 'images/signatures/')) {
            $full = public_path($this->signature_path);
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }
}
