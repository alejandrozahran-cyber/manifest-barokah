<?php
namespace App\Http\Controllers;

use App\Models\VendorPrice;
use App\Support\LikePattern;
use Illuminate\Http\Request;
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
        VendorPrice::create($data);

        return back()->with('success', 'Harga vendor tersimpan dengan sumbernya.');
    }

    public function update(Request $request, VendorPrice $vendorPrice)
    {
        $data = $this->validated($request);
        $data['updated_by'] = $request->user()->id;
        $vendorPrice->update($data);

        return back()->with('success', 'Harga vendor diperbarui. Paket yang memakai harga lama akan ditandai perlu diperbarui sebelum export.');
    }

    public function destroy(VendorPrice $vendorPrice)
    {
        $vendorPrice->delete();

        return back()->with('success', 'Harga vendor dihapus.');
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
