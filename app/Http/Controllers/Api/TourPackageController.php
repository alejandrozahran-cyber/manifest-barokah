<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\TourPackageController as WebTourPackageController;
use App\Models\TourPackage;
use App\Models\VendorPrice;
use App\Support\AiPackageAssistant;
use App\Support\PackageAdvisor;
use App\Support\PackageCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Buat Paket + Elena Travel ✈️ untuk aplikasi Flutter.
 *
 * Logika/validasi/snapshot harga/money-math memakai inti yang
 * sama persis dengan web (persistPackage, syncItems,
 * PackageCalculator): total selalu dihitung ulang server,
 * harga item selalu snapshot Harga Vendor, export (cetak/WA)
 * diblokir bila harga basi/belum terverifikasi.
 * Role: operasional (Admin); owner read-only GET seperti web
 * (middleware role), marketing/tour leader 403.
 *
 * GET    /api/packages                 daftar + calc ringkas
 * GET    /api/packages/meta            vendor aktif, template, kategori/unit
 * POST   /api/packages                 buat paket (items[] opsional)
 * POST   /api/packages/ai-chat         Elena: chat -> draft paket baru
 * GET    /api/packages/{id}            detail + items + calc + advisor
 * PUT    /api/packages/{id}            ubah (items[] mengganti semua item)
 * DELETE /api/packages/{id}            soft-delete
 * POST   /api/packages/{id}/duplicate  duplikat jadi draft
 * GET    /api/packages/{id}/print      HTML cetak (422 bila export diblokir)
 * GET    /api/packages/{id}/whatsapp   teks WA (422 bila export diblokir)
 * POST   /api/packages/{id}/ai-chat    Elena: revisi paket lewat chat
 * POST   /api/packages/{id}/ai-image   generate gambar promo
 * GET    /api/packages/{id}/promo-image unduh gambar promo
 * POST   /api/packages/{id}/ai-video-prompt prompt video promosi
 */
class TourPackageController extends WebTourPackageController
{
    public function index(): JsonResponse
    {
        $packages = TourPackage::with('items.vendorPrice')->latest()->get();

        return response()->json([
            'data' => [
                'packages' => $packages
                    ->map(fn (TourPackage $package) => $this->packagePayload($package, detail: false))
                    ->values()->all(),
                'ai_configured' => AiPackageAssistant::configured(),
            ],
        ]);
    }

    /** Data pendukung form buat/edit paket di aplikasi. */
    public function meta(): JsonResponse
    {
        return response()->json([
            'data' => [
                'vendors' => $this->vendors()
                    ->map(fn (VendorPrice $price) => VendorPriceController::pricePayload($price))
                    ->values()->all(),
                'templates' => PackageAdvisor::templates(),
                'categories' => VendorPrice::CATEGORIES,
                'units' => VendorPrice::UNITS,
                'ai_configured' => AiPackageAssistant::configured(),
            ],
        ]);
    }

    public function show(TourPackage $package): JsonResponse
    {
        $package->load('items.vendorPrice');

        return response()->json(['data' => $this->packagePayload($package, detail: true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $package = $this->persistPackage($request);
        $package->load('items.vendorPrice');

        return response()->json([
            'data' => $this->packagePayload($package, detail: true),
            'message' => 'Paket tersimpan, harga dihitung server.',
        ], 201);
    }

    public function update(Request $request, TourPackage $package): JsonResponse
    {
        $package = $this->persistPackage($request, $package, preserveExisting: true);
        $package->load('items.vendorPrice');

        return response()->json([
            'data' => $this->packagePayload($package, detail: true),
            'message' => 'Paket diperbarui, harga dihitung ulang server.',
        ]);
    }

    public function destroy(TourPackage $package): JsonResponse
    {
        $this->deletePackage($package);

        return response()->json([
            'data' => ['id' => $package->id, 'status' => 'deleted'],
            'message' => 'Paket dihapus.',
        ]);
    }

    public function duplicate(TourPackage $package): JsonResponse
    {
        $copy = $this->duplicatePackage($package);
        $copy->load('items.vendorPrice');

        return response()->json([
            'data' => $this->packagePayload($copy, detail: true),
            'message' => 'Paket diduplikat, sesuaikan untuk pelanggan lain.',
        ], 201);
    }

    /** HTML cetak sama persis web; harga basi/belum verif = 422, bukan PDF. */
    public function print(TourPackage $package): Response|JsonResponse
    {
        $package->load('items.vendorPrice');
        if (! $package->canExport()) {
            return $this->exportBlocked($package, 'Export PDF diblokir');
        }

        $native = request()->boolean('native');

        return response(view('packages.print', [
            'package' => $package,
            'calc' => PackageCalculator::forPackage($package),
            'nativePrint' => $native,
            // Android PrintManager receives only local, self-contained
            // authenticated HTML; no browser cookies or Bearer token
            // are placed inside the document.
            'nativePromoUri' => $native ? $this->nativePromoUri($package) : null,
        ]))->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Embed the same package-specific promo image as the web print view.
     * Never embed remote URLs or look up any other package's image.
     * Missing/invalid legacy images are disclosed in the printable view.
     */
    private function nativePromoUri(TourPackage $package): ?string
    {
        $path = (string) $package->promo_image_path;
        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            return null;
        }
        foreach (['local', 'public'] as $disk) {
            $storage = Storage::disk($disk);
            try {
                if (! $storage->exists($path) || $storage->size($path) > 8 * 1024 * 1024) {
                    continue;
                }
                $bytes = $storage->get($path);
                if (! is_string($bytes) || strlen($bytes) > 8 * 1024 * 1024) {
                    continue;
                }
                $info = @getimagesizefromstring($bytes);
                $mime = $info['mime'] ?? null;
                if (! $info || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
                    || $info[0] < 1 || $info[1] < 1 || $info[0] > 8192 || $info[1] > 8192) {
                    continue;
                }

                return 'data:'.$mime.';base64,'.base64_encode($bytes);
            } catch (\Throwable) {
                // A prior image may have been replaced concurrently.
                // Preserve the proposal without silently hiding the error.
            }
        }

        return null;
    }

    /** Teks WA sama ketatnya dengan web: harga basi/belum verif = 422. */
    public function whatsapp(TourPackage $package): Response|JsonResponse
    {
        $package->load('items.vendorPrice');
        if (! $package->canExport()) {
            return $this->exportBlocked($package, 'Export WhatsApp diblokir');
        }

        // JSON agar klien Flutter (ApiClient) bisa membacanya;
        // teksnya persis sama dengan export WhatsApp web.
        return response()->json([
            'data' => ['text' => $this->whatsappText($package)],
        ]);
    }

    public function aiImage(TourPackage $package): JsonResponse
    {
        try {
            $this->generatePromoImage($package);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => ['id' => $package->id, 'has_promo_image' => true],
            'message' => 'Gambar promosi Elena Travel ✈️ jadi, bisa diunduh dan ikut di PDF.',
        ]);
    }

    public function aiVideoPrompt(TourPackage $package): JsonResponse
    {
        $prompt = AiPackageAssistant::videoPrompt(
            $package->only(['title', 'destination', 'duration_text']));
        $package->update(['promo_video_prompt' => $prompt]);

        return response()->json([
            'data' => ['id' => $package->id, 'promo_video_prompt' => $prompt],
            'message' => 'Prompt video promosi siap disalin. Generate video otomatis belum aktif: provider video gratis via API belum terbukti tersedia.',
        ]);
    }

    private function exportBlocked(TourPackage $package, string $prefix): JsonResponse
    {
        $problems = $package->exportProblems();

        return response()->json([
            'message' => $prefix.': '.implode('; ', $problems)
                .'. Cek ke vendor dan update Harga Vendor dulu.',
            'errors' => ['export' => $problems],
            'blocking' => $problems,
        ], 422);
    }

    private function packagePayload(TourPackage $package, bool $detail): array
    {
        $calc = PackageCalculator::forPackage($package);
        $problems = $package->exportProblems();

        $payload = [
            'id' => $package->id,
            'title' => $package->title,
            'destination' => $package->destination,
            'departure_city' => $package->departure_city,
            'customer_name' => $package->customer_name,
            'duration_text' => $package->duration_text,
            'participants' => (int) $package->participants,
            'foc' => (int) ($package->foc ?? 0),
            'crew' => (int) ($package->crew ?? 0),
            'days' => (int) $package->days,
            'nights' => (int) ($package->nights ?? 0),
            'status' => $package->status,
            'margin_type' => $package->margin_type,
            'margin_value' => $package->margin_value,
            'fee_type' => $package->fee_type,
            'fee_value' => $package->fee_value,
            'dp_type' => $package->dp_type,
            'dp_value' => $package->dp_value,
            'child_percent' => $package->child_percent,
            'single_supplement' => $package->single_supplement,
            'rounding' => $package->rounding,
            'has_promo_image' => (bool) $package->promo_image_path,
            'promo_video_prompt' => $package->promo_video_prompt,
            'created_by' => $package->created_by,
            'created_at' => $package->created_at?->toIso8601String(),
            'updated_at' => $package->updated_at?->toIso8601String(),
            // Total SELALU hasil hitung ulang server, bukan kiriman klien.
            'calc' => $calc,
            'can_export' => $problems === [],
            'export_problems' => $problems,
            'items' => $package->items->map(fn ($item) => [
                'id' => $item->id,
                'vendor_price_id' => $item->vendor_price_id,
                'category' => $item->category,
                'name' => $item->name,
                'unit' => $item->unit,
                'unit_price' => (int) $item->unit_price,
                'capacity' => $item->capacity,
                'occupancy' => $item->occupancy,
                'quantity' => $item->quantity,
                'multiplier' => (int) $item->multiplier,
                'source_vendor' => $item->source_vendor,
                'source_date' => $item->source_date?->format('Y-m-d'),
                'sort' => (int) $item->sort,
                'is_verified' => $item->isVerified(),
                'problem' => $item->problem(),
            ])->values()->all(),
        ];

        if ($detail) {
            $payload += [
                'itinerary' => $package->itinerary,
                'includes' => $package->includes,
                'excludes' => $package->excludes,
                'notes' => $package->notes,
                'ai_messages' => $package->ai_messages ?? [],
                'ai_configured' => AiPackageAssistant::configured(),
                'ai_image_configured' => AiPackageAssistant::providers()['gemini'] !== [],
                'advisor' => PackageAdvisor::analyze($package, $calc),
            ];
        }

        return $payload;
    }
}
