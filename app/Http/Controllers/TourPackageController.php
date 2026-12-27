<?php
namespace App\Http\Controllers;

use App\Models\TourPackage;
use App\Models\VendorPrice;
use App\Support\AiMemoryService;
use App\Support\AiPackageAssistant;
use App\Support\PackageAdvisor;
use App\Support\PackageCalculator;
use App\Support\Rupiah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class TourPackageController extends Controller
{
    public function index()
    {
        return view('packages.index', [
            'packages' => TourPackage::with('items.vendorPrice')->latest()->get(),
            'aiConfigured' => AiPackageAssistant::configured(),
        ]);
    }

    public function create(Request $request)
    {
        $template = PackageAdvisor::templates()[$request->query('template')] ?? [];
        unset($template['label']);

        return view('packages.form', ['templates' => PackageAdvisor::templates(), 'package' => new TourPackage($template + [
                'participants' => 38, 'days' => 3, 'nights' => 1, 'margin_type' => 'percent_price',
            'margin_value' => 10, 'fee_type' => 'none', 'dp_type' => 'percent', 'dp_value' => 30,
                'child_percent' => 75, 'rounding' => 5000,
        ]), 'vendors' => $this->vendors(), 'aiConfigured' => AiPackageAssistant::configured()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $items = $data['items'] ?? [];
        unset($data['items']);
        $data['created_by'] = $request->user()->id;
        $package = DB::transaction(function () use ($data, $items) {
            $package = TourPackage::create($data);
            $this->syncItems($package, $items);
            AiMemoryService::recordDeal($package);

            return $package;
        });

        return redirect()->route('packages.show', $package)->with('success', 'Paket tersimpan, harga dihitung server.');
    }

    public function show(TourPackage $package)
    {
        $package->load('items.vendorPrice');

        $calc = PackageCalculator::forPackage($package);

        return view('packages.show', [
            'package' => $package,
            'calc' => $calc,
            'advisor' => PackageAdvisor::analyze($package, $calc),
            'aiConfigured' => AiPackageAssistant::configured(),
        ]);
    }

    public function edit(TourPackage $package)
    {
        $package->load('items');

        return view('packages.form', ['package' => $package, 'vendors' => $this->vendors(),
            'aiConfigured' => AiPackageAssistant::configured()]);
    }

    public function update(Request $request, TourPackage $package)
    {
        $data = $this->validated($request);
        $items = $data['items'] ?? [];
        unset($data['items']);
        DB::transaction(function () use ($package, $data, $items) {
            $package->update($data);
            $this->syncItems($package, $items);
            AiMemoryService::recordDeal($package);
        });

        return redirect()->route('packages.show', $package)->with('success', 'Paket diperbarui, harga dihitung ulang server.');
    }

    public function destroy(TourPackage $package)
    {
        $package->delete();

        return redirect()->route('packages.index')->with('success', 'Paket dihapus.');
    }

    public function duplicate(TourPackage $package)
    {
        $copy = DB::transaction(function () use ($package) {
            $copy = $package->replicate(['ai_messages']);
            $copy->title = mb_substr($package->title, 0, 180).' (salinan)';
            $copy->status = 'draft';
            $copy->save();
            foreach ($package->items as $item) {
                $copy->items()->create($item->only(['vendor_price_id', 'category', 'name', 'unit', 'unit_price',
                    'capacity', 'occupancy', 'quantity', 'multiplier', 'source_vendor', 'source_date', 'sort']));
            }

            return $copy;
        });

        return redirect()->route('packages.edit', $copy)->with('success', 'Paket diduplikat, sesuaikan untuk pelanggan lain.');
    }

    /**
     * Export PDF (cetak) DIBLOKIR bila ada harga kosong/sumber
     * tidak jelas/harga lama/snapshot berubah, atau Include
     * menjanjikan fasilitas tanpa item biayanya.
     */
    public function print(TourPackage $package)
    {
        $package->load('items.vendorPrice');
        if (! $package->canExport()) {
            return redirect()->route('packages.show', $package)
                ->withErrors(['export' => 'Export PDF diblokir: '.implode('; ', $package->exportProblems())
                    .'. Cek ke vendor dan update Harga Vendor dulu.']);
        }

        return view('packages.print', ['package' => $package, 'calc' => PackageCalculator::forPackage($package)]);
    }

    /** Teks WA sama ketatnya dengan PDF: harga basi/belum verif = diblokir, bukan catatan internal. */
    public function whatsapp(TourPackage $package)
    {
        $package->load('items.vendorPrice');
        if (! $package->canExport()) {
            return redirect()->route('packages.show', $package)
                ->withErrors(['export' => 'Export WhatsApp diblokir: '.implode('; ', $package->exportProblems())
                    .'. Cek ke vendor dan update Harga Vendor dulu.']);
        }
        $calc = PackageCalculator::forPackage($package);
        $lines = [
            '*Penawaran Paket '.AiPackageAssistant::stripPriceClaims($package->title).'*',
            trim(($package->duration_text ?? '').' '.($package->destination ?? '')),
            'Harga: '.Rupiah::format($calc['price_per_pax']).'/pax (min. '.$package->participants.' pax)',
            'DP: '.Rupiah::format($calc['dp_per_pax']).'/pax',
            '', '*Include:*', AiPackageAssistant::stripPriceClaims((string) $package->includes),
            '', '*Exclude:*', AiPackageAssistant::stripPriceClaims((string) $package->excludes),
        ];

        return response(implode("
", $lines))->header('Content-Type', 'text/plain; charset=utf-8');
    }

    /**
     * Chat Elena Travel ✈️ dari halaman daftar / buat paket baru: paket belum ada,
     * jadi hasil chat langsung disimpan sebagai draft paket baru lalu
     * pengguna diarahkan ke halaman paketnya untuk lanjut revisi.
     * Harga snapshot selalu dari Harga Vendor, bukan angka karangan AI.
     */
    public function aiChatDraft(Request $request)
    {
        $request->validate([
            'message' => 'required|string|max:4000',
            'context' => 'nullable|array',
            'context.title' => 'nullable|string|max:191',
            'context.destination' => 'nullable|string|max:191',
            'context.departure_city' => 'nullable|string|max:191',
            'context.duration_text' => 'nullable|string|max:50',
            'context.participants' => 'nullable|integer|min:1|max:1000',
            'context.days' => 'nullable|integer|min:1|max:60',
            'context.nights' => 'nullable|integer|min:0|max:60',
        ]);
        $context = array_filter($request->input('context', []), fn ($v) => $v !== null && $v !== '');
        $messages = [['role' => 'user', 'content' => $request->message]];

        try {
            $result = AiPackageAssistant::chat($messages, $context,
                AiMemoryService::relevantFor($request->user(), $context));
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $data = $result['data'];
        $package = DB::transaction(function () use ($data, $context, $messages, $request) {
            $package = TourPackage::create($this->aiMeta($data, $context) + [
                'title' => $this->aiText($data, 'title') ?? ($context['title'] ?? 'Paket Baru Elena Travel ✈️'),
                'participants' => $this->aiInt($data, 'participants', 1, 1000) ?? (int) ($context['participants'] ?? 30),
                'days' => $this->aiInt($data, 'days', 1, 60) ?? (int) ($context['days'] ?? 1),
                'nights' => $this->aiInt($data, 'nights', 0, 60) ?? (int) ($context['nights'] ?? 0),
                'margin_type' => 'percent_price', 'margin_value' => 10,
                'fee_type' => 'none', 'fee_value' => 0,
                'dp_type' => 'percent', 'dp_value' => 30,
                'child_percent' => 75, 'rounding' => 5000,
                'status' => 'draft', 'created_by' => $request->user()->id,
            ]);
            $this->applyAiResult($package, $data, $messages);

            return $package;
        });

        return response()->json($this->aiChatPayload($request, $package, $result, $data) + [
            'package_id' => $package->id,
            'redirect_url' => route('packages.show', $package),
        ]);
    }

    /** AI chat: revisi itinerary/item lewat chat. Harga snapshot selalu dari DB. */
    public function aiChat(Request $request, TourPackage $package)
    {
        $request->validate(['message' => 'required|string|max:4000']);
        $messages = $package->ai_messages ?? [];
        $messages[] = ['role' => 'user', 'content' => $request->message];

        try {
            $context = $package->only([
                'title', 'destination', 'departure_city', 'duration_text', 'participants',
                'foc', 'crew', 'days', 'nights', 'itinerary', 'includes', 'excludes', 'notes',
            ]);
            $result = AiPackageAssistant::chat($messages, $context,
                AiMemoryService::relevantFor($request->user(), $context));
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $this->applyAiResult($package, $result['data'], $messages);

        return response()->json($this->aiChatPayload($request, $package, $result, $result['data']));
    }

    /** Terapkan hasil AI ke paket: meta, itinerary, item (snapshot DB), riwayat chat. */
    private function applyAiResult(TourPackage $package, array $data, array $messages): void
    {
        $data = AiPackageAssistant::sanitizeAiData($data);
        $messages[] = ['role' => 'assistant', 'content' => mb_substr((string) ($data['reply'] ?? ''), 0, 4000)];
        $update = $this->aiMeta($data, []);
        foreach (['itinerary' => 20000, 'includes' => 10000, 'excludes' => 10000, 'notes' => 10000] as $field => $max) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $update[$field] = mb_substr($data[$field], 0, $max);
            }
        }
        foreach (['participants' => [1, 1000], 'days' => [1, 60], 'nights' => [0, 60]] as $field => [$min, $max]) {
            $value = $this->aiInt($data, $field, $min, $max);
            if ($value !== null) {
                $update[$field] = $value;
            }
        }
        $update['ai_messages'] = array_slice($messages, -40);
        DB::transaction(function () use ($package, $update, $data) {
            $package->update($update);
            if (! empty($data['items']) && is_array($data['items'])) {
                $this->syncItems($package, $data['items']);
            }
        });
    }

    /** Field teks paket dari jawaban AI (atau konteks form), dibersihkan. */
    private function aiMeta(array $data, array $context): array
    {
        $meta = [];
        foreach (['destination' => 191, 'departure_city' => 191, 'duration_text' => 50] as $field => $max) {
            $value = $this->aiText($data, $field) ?? ($context[$field] ?? null);
            if ($value) {
                $meta[$field] = mb_substr(AiPackageAssistant::stripPriceClaims((string) $value), 0, $max);
            }
        }

        return $meta;
    }

    private function aiText(array $data, string $field): ?string
    {
        $value = $data[$field] ?? null;

        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 191) : null;
    }

    private function aiInt(array $data, string $field, int $min, int $max): ?int
    {
        $value = $data[$field] ?? null;

        return is_numeric($value) && (int) $value >= $min && (int) $value <= $max ? (int) $value : null;
    }

    private function aiChatPayload(Request $request, TourPackage $package, array $result, array $data): array
    {
        $memoriesSaved = AiMemoryService::captureFromAi($request->user(), $data['memories'] ?? null, $package->id);
        $package->load('items.vendorPrice');

        return [
            'provider' => $result['provider'],
            'memories_saved' => $memoriesSaved,
            'reply' => $data['reply'] ?? '',
            'calc' => PackageCalculator::forPackage($package),
            'blocking' => collect($package->exportProblems())->values(),
        ];
    }

    /** Generate gambar promosi (Gemini image, stacking key). Tanpa harga/fasilitas karangan. */
    public function aiImage(TourPackage $package)
    {
        try {
            $img = AiPackageAssistant::generateImage($package->only(['title', 'destination', 'duration_text']));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['media' => $e->getMessage()]);
        }
        $ext = str_contains($img['mime'], 'jpeg') ? 'jpg' : 'png';
        $path = 'package-media/package-'.$package->id.'-'.now()->format('YmdHis').'.'.$ext;
        Storage::disk('public')->put($path, $img['bytes']);
        $package->update(['promo_image_path' => $path]);

        return back()->with('success', 'Gambar promosi Elena Travel ✈️ jadi, bisa diunduh dan ikut di PDF.');
    }

    public function promoImage(TourPackage $package)
    {
        abort_unless($package->promo_image_path && Storage::disk('public')->exists($package->promo_image_path), 404);

        return Storage::disk('public')->download($package->promo_image_path);
    }

    /**
     * Video: provider video gratis via API belum terbukti tersedia, jadi
     * siapkan prompt video siap pakai (Google Flow/Veo/dll), jangan klaim generate.
     */
    public function aiVideoPrompt(TourPackage $package)
    {
        $prompt = AiPackageAssistant::videoPrompt($package->only(['title', 'destination', 'duration_text']));
        $package->update(['promo_video_prompt' => $prompt]);

        return back()->with('success', 'Prompt video promosi siap disalin. Generate video otomatis belum aktif: provider video gratis via API belum terbukti tersedia.');
    }

    private function vendors()
    {
        return VendorPrice::where('is_active', true)->orderBy('category')->orderBy('name')->get();
    }

    /**
     * Snapshot harga+sumber dari Harga Vendor. Item manual tanpa vendor
     * boleh disimpan sebagai draft, tetapi tidak terverifikasi dan
     * memblokir export. Angka harga kiriman form/AI tidak dipercaya
     * bila vendor_price_id valid: selalu ambil dari database.
     */
    private function syncItems(TourPackage $package, array $items): void
    {
        // Hapus+isi ulang dalam SATU transaksi: kegagalan di tengah
        // tidak meninggalkan paket tanpa item. Item AI divalidasi
        // setara form manual (whitelist, batas angka, maks 100).
        DB::transaction(function () use ($package, $items) {
            $package->items()->delete();
            foreach (array_slice(array_values($items), 0, 100) as $idx => $item) {
                if (! is_array($item) || ! is_string($item['name'] ?? null) || trim($item['name']) === '') {
                    continue;
                }
                $vendorId = $item['vendor_price_id'] ?? null;
                $vendor = is_numeric($vendorId)
                    ? VendorPrice::where('is_active', true)->find((int) $vendorId)
                    : null;
                $intIn = fn ($v, int $min, int $max) => is_numeric($v) && (int) $v >= $min && (int) $v <= $max ? (int) $v : null;
                $quantity = is_numeric($item['quantity'] ?? null) ? (float) $item['quantity'] : 1.0;
                $package->items()->create([
                    'vendor_price_id' => $vendor?->id,
                    'category' => $vendor?->category
                        ?? (in_array($item['category'] ?? '', VendorPrice::CATEGORIES, true) ? $item['category'] : 'lainnya'),
                    'name' => mb_substr($vendor?->name ?? trim($item['name']), 0, 191),
                    'unit' => $vendor?->unit ?? (in_array($item['unit'] ?? '', VendorPrice::UNITS, true) ? $item['unit'] : 'per_pax'),
                    'unit_price' => $vendor?->price ?? 0,
                    'capacity' => $intIn($item['capacity'] ?? null, 1, 500),
                    'occupancy' => $intIn($item['occupancy'] ?? null, 1, 20),
                    'quantity' => min(1000.0, max(0.01, $quantity)),
                    'multiplier' => $intIn($item['multiplier'] ?? 1, 1, 100) ?? 1,
                    'source_vendor' => $vendor?->vendor_name,
                    'source_date' => $vendor?->verified_at,
                    'sort' => $idx,
                ]);
            }
        });
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'destination' => 'nullable|string|max:191',
            'departure_city' => 'nullable|string|max:191',
            'customer_name' => 'nullable|string|max:191',
            'duration_text' => 'nullable|string|max:50',
                'participants' => 'required|integer|min:1|max:1000',
            'foc' => 'nullable|integer|min:0|max:100',
            'crew' => 'nullable|integer|min:0|max:100',
                'days' => 'required|integer|min:1|max:60',
                'nights' => 'nullable|integer|min:0|max:60',
            'itinerary' => 'nullable|string|max:20000',
            'includes' => 'nullable|string|max:10000',
            'excludes' => 'nullable|string|max:10000',
            'notes' => 'nullable|string|max:10000',
                'margin_type' => ['required', Rule::in(['percent_price', 'percent_cost', 'per_pax', 'total', 'none'])],
            'margin_value' => 'nullable|numeric|min:0',
                'fee_type' => ['required', Rule::in(['percent_price', 'percent_cost', 'per_pax', 'total', 'none'])],
            'fee_value' => 'nullable|numeric|min:0',
                'dp_type' => ['required', Rule::in(['percent', 'fixed'])],
            'dp_value' => 'nullable|numeric|min:0',
                'child_percent' => 'nullable|numeric|min:0|max:100',
            'single_supplement' => 'nullable|integer|min:0|max:1000000000000',
            'rounding' => 'nullable|integer|min:1|max:1000000',
                'status' => ['nullable', Rule::in(['draft', 'sent', 'deal'])],
            'items' => 'nullable|array|max:100',
            'items.*.name' => 'nullable|string|max:191',
            'items.*.category' => ['nullable', Rule::in(VendorPrice::CATEGORIES)],
            'items.*.vendor_price_id' => 'nullable|integer|exists:vendor_prices,id',
            'items.*.unit' => ['nullable', Rule::in(VendorPrice::UNITS)],
            'items.*.capacity' => 'nullable|integer|min:1|max:500',
            'items.*.occupancy' => 'nullable|integer|min:1|max:20',
            'items.*.quantity' => 'nullable|numeric|min:0.01|max:1000',
            'items.*.multiplier' => 'nullable|integer|min:1|max:100',
        ]);
        // Batas persen: percent_price maks 90% sendiri dan
        // margin+fee gabungan wajib <100% harga; percent_cost
        // maks 200%; DP persen maks 100%.
        $errors = [];
        $pctPrice = 0.0;
        foreach (['margin', 'fee'] as $kind) {
            $type = $data[$kind.'_type'] ?? 'none';
            $value = (float) ($data[$kind.'_value'] ?? 0);
            if ($type === 'percent_price') {
                $pctPrice += $value;
                if ($value > 90) {
                    $errors[$kind.'_value'] = ucfirst($kind).' persen harga maksimal 90%.';
                }
            }
            if ($type === 'percent_cost' && $value > 200) {
                $errors[$kind.'_value'] = ucfirst($kind).' persen modal maksimal 200%.';
            }
        }
        if ($pctPrice >= 100) {
            $errors['margin_value'] = 'Margin + fee persen harga gabungan harus di bawah 100%.';
        }
        if (($data['dp_type'] ?? 'percent') === 'percent' && (float) ($data['dp_value'] ?? 0) > 100) {
            $errors['dp_value'] = 'DP persen maksimal 100% dari harga.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }
}
