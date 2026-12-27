<?php
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\VendorPrice;
use App\Support\LikePattern;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class VendorPriceController extends Controller
{
    public function index(Request $request)
    {
        // Pencarian dibatasi: query maks 100 karakter, kategori
        // whitelist, wildcard LIKE dari pengguna jadi karakter biasa.
        $validated = $request->validate([
            'q' => 'nullable|string|max:100',
            'category' => ['nullable', Rule::in(VendorPrice::CATEGORIES)],
        ]);
        $prices = LikePattern::search(
            VendorPrice::with('updater')
                ->when(! empty($validated['category']), fn ($q) => $q->where('category', $validated['category'])),
            ['name', 'destination', 'vendor_name'],
            $validated['q'] ?? null
        )->orderBy('category')->orderBy('name')->limit(500)->get();

        return view('vendor-prices.index', ['prices' => $prices]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['updated_by'] = $request->user()->id;
        $price = VendorPrice::create($data);
        AuditLog::record('vendor_price.created', 'Harga vendor dibuat: '.$price->name.' ('.$price->vendor_name.')', $price);

        return back()->with('success', 'Harga vendor tersimpan dengan sumbernya.');
    }

    public function update(Request $request, VendorPrice $vendorPrice)
    {
        $data = $this->validated($request);
        $data['updated_by'] = $request->user()->id;
        $vendorPrice->update($data);
        AuditLog::record('vendor_price.updated', 'Harga vendor diperbarui: '.$vendorPrice->name.' ('.$vendorPrice->vendor_name.')', $vendorPrice);

        return back()->with('success', 'Harga vendor diperbarui. Paket yang memakai harga lama akan ditandai perlu diperbarui sebelum export.');
    }

    public function destroy(Request $request, VendorPrice $vendorPrice)
    {
        // Soft-delete tanpa kolom deleted_at: nonaktifkan, jangan
        // hapus barisnya. Paket yang memakai harga ini langsung
        // ditandai berubah/diblokir export (vendor nonaktif),
        // snapshot + riwayat sumbernya tetap utuh untuk audit,
        // dan bisa diaktifkan lagi lewat form edit.
        DB::transaction(function () use ($request, $vendorPrice) {
            $vendorPrice->update(['is_active' => false, 'updated_by' => $request->user()->id]);
            AuditLog::record('vendor_price.deleted',
                'Harga vendor dinonaktifkan (soft-delete): '.$vendorPrice->name.' ('.$vendorPrice->vendor_name.')',
                $vendorPrice);
        });

        return back()->with('success', 'Harga vendor dinonaktifkan. Paket yang memakai harga ini ditandai perlu diperbarui sebelum export; aktifkan lagi lewat edit bila perlu.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'category' => ['required', Rule::in(VendorPrice::CATEGORIES)],
            'name' => 'required|string|max:191',
            'destination' => 'nullable|string|max:191',
            'vendor_name' => 'required|string|max:191',
            'unit' => ['required', Rule::in(VendorPrice::UNITS)],
            'price' => 'required|integer|min:1|max:1000000000000',
            // Catatan sumber WAJIB: tanpa ini harga tidak pernah
            // berstatus terverifikasi (lihat VendorPrice::isVerified).
            'source_note' => 'required|string|min:3|max:500',
            'verified_at' => 'required|date|before_or_equal:today',
            'is_active' => 'boolean',
        ], [
            'source_note.required' => 'Catatan sumber wajib diisi (mis. WA vendor, tanggal, syarat jumlah peserta) supaya harga bisa terverifikasi.',
        ]);
    }
}
