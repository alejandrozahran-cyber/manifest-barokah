<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\VendorPriceController as WebVendorPriceController;
use App\Models\VendorPrice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Harga Vendor untuk aplikasi Flutter (Admin/operasional;
 * owner read-only GET seperti web, marketing/TL 403).
 * Validasi + audit sama persis web: catatan sumber wajib,
 * harga basi (>30 hari) ditandai dan memblokir export paket.
 *
 * GET    /api/vendor-prices?q=&category=
 * POST   /api/vendor-prices
 * GET    /api/vendor-prices/{id}
 * PUT    /api/vendor-prices/{id}
 * DELETE /api/vendor-prices/{id}  (nonaktifkan, baris utuh)
 */
class VendorPriceController extends WebVendorPriceController
{
    public function index(Request $request): JsonResponse
    {
        $prices = $this->priceQuery($request)->limit(500)->get();

        return response()->json([
            'data' => [
                'vendor_prices' => $prices
                    ->map(fn (VendorPrice $price) => self::pricePayload($price))
                    ->values()->all(),
                'categories' => VendorPrice::CATEGORIES,
                'units' => VendorPrice::UNITS,
                'stale_days' => VendorPrice::STALE_DAYS,
            ],
        ]);
    }

    public function show(VendorPrice $vendorPrice): JsonResponse
    {
        $vendorPrice->load('updater');

        return response()->json(['data' => self::pricePayload($vendorPrice)]);
    }

    public function store(Request $request): JsonResponse
    {
        $price = $this->storePrice($request);
        $price->load('updater');

        return response()->json([
            'data' => self::pricePayload($price),
            'message' => 'Harga vendor tersimpan dengan sumbernya.',
        ], 201);
    }

    public function update(Request $request, VendorPrice $vendorPrice): JsonResponse
    {
        $this->updatePrice($request, $vendorPrice);
        $vendorPrice->load('updater');

        return response()->json([
            'data' => self::pricePayload($vendorPrice),
            'message' => 'Harga vendor diperbarui. Paket yang memakai harga lama akan ditandai perlu diperbarui sebelum export.',
        ]);
    }

    public function destroy(Request $request, VendorPrice $vendorPrice): JsonResponse
    {
        $this->deactivatePrice($request, $vendorPrice);

        return response()->json([
            'data' => self::pricePayload($vendorPrice->fresh()),
            'message' => 'Harga vendor dinonaktifkan. Paket yang memakai harga ini ditandai perlu diperbarui sebelum export; aktifkan lagi lewat edit bila perlu.',
        ]);
    }

    /** Bentuk JSON satu Harga Vendor (dipakai juga meta paket). */
    public static function pricePayload(VendorPrice $price): array
    {
        return [
            'id' => $price->id,
            'category' => $price->category,
            'name' => $price->name,
            'destination' => $price->destination,
            'vendor_name' => $price->vendor_name,
            'unit' => $price->unit,
            'price' => (int) $price->price,
            'currency' => $price->currency,
            'source_note' => $price->source_note,
            'verified_at' => $price->verified_at?->format('Y-m-d'),
            'is_active' => (bool) $price->is_active,
            'is_stale' => $price->isStale(),
            'is_verified' => $price->isVerified(),
            'problem' => $price->problem(),
            'updated_by' => $price->updated_by,
            'updater_name' => $price->relationLoaded('updater')
                ? $price->updater?->name : null,
            'created_at' => $price->created_at?->toIso8601String(),
            'updated_at' => $price->updated_at?->toIso8601String(),
        ];
    }
}
