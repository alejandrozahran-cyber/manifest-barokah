<?php
namespace App\Http\Controllers;

use App\Models\VendorPrice;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VendorPriceController extends Controller
{
    public function index(Request $request)
    {
        $prices = VendorPrice::with('updater')
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->category))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->q.'%')
                ->orWhere('destination', 'like', '%'.$request->q.'%')
                ->orWhere('vendor_name', 'like', '%'.$request->q.'%')))
            ->orderBy('category')->orderBy('name')->get();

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

        return back()->with('success', 'Harga vendor diperbarui.');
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
            'price' => 'required|integer|min:1',
            'source_note' => 'nullable|string|max:500',
            'verified_at' => 'required|date|before_or_equal:today',
            'is_active' => 'boolean',
        ]);
    }
}
