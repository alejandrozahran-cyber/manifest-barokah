<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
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
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

        // Peserta TIDAK diisi default karangan: user wajib mengisi
        // jumlah peserta bayar sendiri (validasi required).
        return view('packages.form', ['templates' => PackageAdvisor::templates(), 'package' => new TourPackage($template + [
            'days' => 3, 'nights' => 1, 'margin_type' => 'percent_price',
            'margin_value' => 10, 'fee_type' => 'none', 'dp_type' => 'percent', 'dp_value' => 30,
            'child_percent' => 75, 'rounding' => 5000,
        ]), 'vendors' => $this->vendors(), 'aiConfigured' => AiPackageAssistant::configured()]);
    }

    public function store(Request $request)
    {
        $package = $this->persistPackage($request);

        return redirect()->route('packages.show', $package)->with('success', 'Paket tersimpan, harga dihitung server.');
    }

    /**
     * Inti simpan paket web + API: validasi sama, item snapshot
     * Harga Vendor, total selalu dihitung ulang server
     * (PackageCalculator) — angka kiriman klien/AI tidak dipercaya.
     */
    protected function persistPackage(Request $request, ?TourPackage $package = null, bool $preserveExisting = false): TourPackage
    {
        $data = $this->validated($request);
        $items = $data['items'] ?? [];
        unset($data['items']);
        if ($package === null) {
            $data['created_by'] = $request->user()->id;
        }

        return DB::transaction(function () use ($package, $data, $items, $preserveExisting) {
            if ($package === null) {
                $package = TourPackage::create($data);
            } else {
                $package = TourPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
                $package->update($data);
            }
            if ($preserveExisting) {
                $items = $this->snapshotItemsFromDatabase($package, $items);
            }
            $this->syncItems($package, $items, allowPreserve: $preserveExisting);
            AiMemoryService::recordDeal($package);

            return $package;
        });
    }

    /**
     * Aplikasi dapat mempertahankan snapshot yang sudah ada saat hanya
     * mengubah detail/kuantitas. Snapshot SELALU dari item paket sendiri,
     * bukan angka/sumber yang dikirim klien. Pilih vendor ulang = refresh
     * secara eksplisit. Snapshot basi tetap memblokir export.
     */
    protected function snapshotItemsFromDatabase(TourPackage $package, array $items): array
    {
        $existing = $package->items()->lockForUpdate()->get()->keyBy('id');
        $seen = [];
        foreach ($items as $index => &$item) {
            if (! is_array($item)) {
                continue;
            }
            $id = $item['preserve_item_id'] ?? null;
            if ($id === null) {
                unset($item['_preserve'], $item['_unit_price'], $item['_source_vendor'], $item['_source_date']);

                continue;
            }
            if (isset($seen[$id]) || ! $existing->has($id)) {
                throw ValidationException::withMessages([
                    'items.'.$index.'.preserve_item_id' => 'Snapshot item tidak tersedia atau dobel. Muat ulang paket.',
                ]);
            }
            $snapshot = $existing->get($id);
            $seen[$id] = true;
            // Jangan izinkan parameter preserve sekaligus ganti vendor.
            if (isset($item['vendor_price_id'])
                && (int) $item['vendor_price_id'] !== (int) $snapshot->vendor_price_id) {
                throw ValidationException::withMessages([
                    'items.'.$index.'.vendor_price_id' => 'Pilih pertahankan snapshot atau ganti vendor, bukan keduanya.',
                ]);
            }
            $item = [
                '_preserve' => true,
                'vendor_price_id' => $snapshot->vendor_price_id,
                'name' => $snapshot->name,
                'category' => $snapshot->category,
                'unit' => $snapshot->unit,
                '_unit_price' => $snapshot->unit_price,
                '_source_vendor' => $snapshot->source_vendor,
                '_source_date' => $snapshot->source_date,
                'capacity' => array_key_exists('capacity', $item) ? $item['capacity'] : $snapshot->capacity,
                'occupancy' => array_key_exists('occupancy', $item) ? $item['occupancy'] : $snapshot->occupancy,
                'quantity' => $item['quantity'] ?? $snapshot->quantity,
                'multiplier' => $item['multiplier'] ?? $snapshot->multiplier,
            ];
        }
        unset($item);

        return $items;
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
        $this->persistPackage($request, $package);

        return redirect()->route('packages.show', $package)->with('success', 'Paket diperbarui, harga dihitung ulang server.');
    }

    public function destroy(TourPackage $package)
    {
        $this->deletePackage($package);

        return redirect()->route('packages.index')->with('success', 'Paket dihapus.');
    }

    /** Soft-delete paket (web + API): status 'deleted', data + audit utuh. */
    protected function deletePackage(TourPackage $package): void
    {
        // Soft-delete (status 'deleted', disembunyikan global scope
        // model): data paket + item + gambar promo tidak hilang
        // permanen dan tercatat di audit log.
        DB::transaction(function () use ($package) {
            $package->update(['status' => 'deleted']);
            AuditLog::record('package.deleted', 'Paket dihapus (soft-delete): '.$package->title, $package);
        });
    }

    public function duplicate(TourPackage $package)
    {
        $copy = $this->duplicatePackage($package);

        return redirect()->route('packages.edit', $copy)->with('success', 'Paket diduplikat, sesuaikan untuk pelanggan lain.');
    }

    /** Inti duplikat paket web + API (salinan draft, tanpa riwayat chat AI). */
    protected function duplicatePackage(TourPackage $package): TourPackage
    {
        return DB::transaction(function () use ($package) {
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

        return response($this->whatsappText($package))
            ->header('Content-Type', 'text/plain; charset=utf-8');
    }

    /** Teks penawaran WA (web + API); pemanggil wajib cek canExport() dulu. */
    protected function whatsappText(TourPackage $package): string
    {
        $calc = PackageCalculator::forPackage($package);
        $lines = [
            '*Penawaran Paket '.AiPackageAssistant::stripPriceClaims($package->title).'*',
            trim(($package->duration_text ?? '').' '.($package->destination ?? '')),
            'Harga: '.Rupiah::format($calc['price_per_pax']).'/pax (min. '.$package->participants.' pax)',
            'DP: '.Rupiah::format($calc['dp_per_pax']).'/pax',
            '', '*Include:*', AiPackageAssistant::stripPriceClaims((string) $package->includes),
            '', '*Exclude:*', AiPackageAssistant::stripPriceClaims((string) $package->excludes),
        ];

        return implode("\n", $lines);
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
        // Jumlah peserta tidak boleh dikarang (dulu default 30):
        // bila user & Elena sama-sama tidak menyebutnya, minta
        // klarifikasi dan JANGAN buat paket dengan angka tebakan.
        $participants = $this->aiInt($data, 'participants', 1, 1000)
            ?? (isset($context['participants']) ? (int) $context['participants'] : null);
        if ($participants === null) {
            return response()->json([
                'error' => 'Jumlah peserta belum disebut. Sebutkan dulu berapa peserta bayarnya (mis. "untuk 38 peserta"), baru Elena susun paketnya — jumlah peserta tidak ditebak.',
                'reply' => $data['reply'] ?? '',
            ], 422);
        }
        $package = DB::transaction(function () use ($data, $context, $messages, $request, $participants) {
            $package = TourPackage::create($this->aiMeta($data, $context) + [
                'title' => $this->aiText($data, 'title') ?? ($context['title'] ?? 'Paket Baru Elena Travel ✈️'),
                'participants' => $participants,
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

        $notice = $this->applyAiResult($package, $result['data'], $messages, $request->message);
        if ($notice !== null) {
            $result['data']['reply'] = trim(($result['data']['reply'] ?? '')."\n".$notice);
        }

        return response()->json($this->aiChatPayload($request, $package, $result, $result['data']));
    }

    /**
     * Terapkan hasil AI ke paket: meta, itinerary, item (snapshot DB),
     * riwayat chat. Pengaman akurasi:
     * - teks kosong dari AI TIDAK menimpa teks paket yang sudah ada;
     * - jumlah peserta hanya berubah bila pesan user memang
     *   menyebut peserta/pax/orang (AI tidak mengarang peserta);
     * - item AI yang parsial TIDAK mengganti semua item lama:
     *   item lama yang tidak disebut AI dipertahankan apa adanya
     *   (snapshot harga/sumbernya utuh), item baru ditambahkan,
     *   item yang sama diperbarui jumlahnya. Menghapus item
     *   tetap lewat form manual, bukan diam-diam lewat chat.
     *
     * @return string|null catatan untuk ditampilkan ke pengguna
     */
    private function applyAiResult(TourPackage $package, array $data, array $messages, ?string $userMessage = null): ?string
    {
        $data = AiPackageAssistant::sanitizeAiData($data);
        $messages[] = ['role' => 'assistant', 'content' => mb_substr((string) ($data['reply'] ?? ''), 0, 4000)];
        $update = $this->aiMeta($data, []);
        foreach (['itinerary' => 20000, 'includes' => 10000, 'excludes' => 10000, 'notes' => 10000] as $field => $max) {
            if (isset($data[$field]) && is_string($data[$field]) && trim($data[$field]) !== '') {
                $update[$field] = mb_substr($data[$field], 0, $max);
            }
        }
        foreach (['days' => [1, 60], 'nights' => [0, 60]] as $field => [$min, $max]) {
            $value = $this->aiInt($data, $field, $min, $max);
            if ($value !== null) {
                $update[$field] = $value;
            }
        }
        $participants = $this->aiInt($data, 'participants', 1, 1000);
        if ($participants !== null && ($userMessage === null
            || preg_match('/\b(peserta|pax|orang|rombongan|siswa|murid|karyawan|peserta bayar)\b/iu', $userMessage))) {
            $update['participants'] = $participants;
        }
        $update['ai_messages'] = array_slice($messages, -40);
        $notice = null;
        DB::transaction(function () use ($package, $update, $data, &$notice) {
            $package->update($update);
            if (! empty($data['items']) && is_array($data['items'])) {
                $existing = $package->items()->get();
                if ($existing->isEmpty()) {
                    $this->syncItems($package, $data['items']);
                } else {
                    [$merged, $omitted] = $this->mergeAiItems($existing, $data['items']);
                    $this->syncItems($package, $merged, allowPreserve: true);
                    if ($omitted > 0) {
                        $notice = 'Catatan: '.$omitted.' item lama yang tidak disebut Elena tetap dipertahankan '
                            .'(tidak dihapus otomatis lewat chat). Hapus manual di form bila memang tidak dipakai.';
                    }
                }
            }
        });

        return $notice;
    }

    /**
     * Gabungkan item AI ke item lama (diff aman): item lama selalu
     * dipertahankan dengan snapshot harga/sumber persis seperti
     * semula; item AI yang sama (vendor sama / nama+kategori sama)
     * hanya memperbarui capacity/occupancy/quantity/multiplier;
     * item AI baru ditambahkan di akhir.
     *
     * @return array{0: array, 1: int} [item gabungan, jumlah item lama yang tidak disebut AI]
     */
    private function mergeAiItems($existing, array $aiItems): array
    {
        $signature = fn ($vendorId, $category, $name) => is_numeric($vendorId) && (int) $vendorId > 0
            ? 'v'.(int) $vendorId
            : mb_strtolower(trim((string) $category).'|'.trim((string) $name));
        $merged = [];
        $indexBySignature = [];
        foreach ($existing as $item) {
            $indexBySignature[$signature($item->vendor_price_id, $item->category, $item->name)] = count($merged);
            $merged[] = [
                'vendor_price_id' => $item->vendor_price_id,
                'category' => $item->category,
                'name' => $item->name,
                'unit' => $item->unit,
                'capacity' => $item->capacity,
                'occupancy' => $item->occupancy,
                'quantity' => $item->quantity,
                'multiplier' => $item->multiplier,
                '_preserve' => true,
                '_unit_price' => $item->unit_price,
                '_source_vendor' => $item->source_vendor,
                '_source_date' => $item->source_date?->format('Y-m-d'),
            ];
        }
        $mentioned = [];
        foreach (array_slice(array_values($aiItems), 0, 100) as $aiItem) {
            if (! is_array($aiItem) || ! is_string($aiItem['name'] ?? null) || trim($aiItem['name']) === '') {
                continue;
            }
            $sig = $signature($aiItem['vendor_price_id'] ?? null, $aiItem['category'] ?? '', $aiItem['name']);
            if (isset($indexBySignature[$sig])) {
                $mentioned[$sig] = true;
                $idx = $indexBySignature[$sig];
                foreach (['capacity', 'occupancy', 'quantity', 'multiplier'] as $field) {
                    if (isset($aiItem[$field]) && is_numeric($aiItem[$field])) {
                        $merged[$idx][$field] = $aiItem[$field];
                    }
                }
            } else {
                $indexBySignature[$sig] = count($merged);
                $mentioned[$sig] = true;
                $merged[] = $aiItem;
            }
        }
        $omitted = 0;
        foreach ($existing as $item) {
            if (! isset($mentioned[$signature($item->vendor_price_id, $item->category, $item->name)])) {
                $omitted++;
            }
        }

        return [array_slice($merged, 0, 100), $omitted];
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
            $this->generatePromoImage($package);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['media' => $e->getMessage()]);
        }

        return back()->with('success', 'Gambar promosi Elena Travel ✈️ jadi, bisa diunduh dan ikut di PDF.');
    }

    /** Inti generate gambar promo web + API; gagal = RuntimeException ramah. */
    protected function generatePromoImage(TourPackage $package): void
    {
        $img = AiPackageAssistant::generateImage($package->only(['title', 'destination', 'duration_text']));
        // Byte sudah divalidasi MIME/ukuran + di-resize di
        // AiPackageAssistant::validatePromoImage. Simpan di disk
        // PRIVAT dengan nama acak (bukan public + timestamp yang
        // bisa ditebak); akses hanya lewat route promoImage.
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$img['mime']] ?? 'png';
        $path = 'package-media/package-'.$package->id.'-'.Str::random(32).'.'.$ext;
        $oldPath = $package->promo_image_path;
        if (! Storage::disk('local')->put($path, $img['bytes'])) {
            throw new \RuntimeException('Gambar promosi gagal disimpan di server.');
        }
        $package->update(['promo_image_path' => $path]);
        if ($oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
            Storage::disk('public')->delete($oldPath); // file lama pra-privat
        }
    }

    public function promoImage(TourPackage $package)
    {
        // Disk privat utama; fallback public hanya untuk file lama
        // sebelum gambar promo dipindah ke privat.
        abort_unless($package->promo_image_path, 404);
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($package->promo_image_path)) {
                return Storage::disk($disk)->download($package->promo_image_path);
            }
        }
        abort(404);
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

    protected function vendors()
    {
        return VendorPrice::where('is_active', true)->orderBy('category')->orderBy('name')->get();
    }

    /**
     * Snapshot harga+sumber dari Harga Vendor. Item manual tanpa vendor
     * boleh disimpan sebagai draft, tetapi tidak terverifikasi dan
     * memblokir export. Angka harga kiriman form/AI tidak dipercaya
     * bila vendor_price_id valid: selalu ambil dari database.
     */
    protected function syncItems(TourPackage $package, array $items, bool $allowPreserve = false): void
    {
        // Hapus+isi ulang dalam SATU transaksi: kegagalan di tengah
        // tidak meninggalkan paket tanpa item. Item AI divalidasi
        // setara form manual (whitelist, batas angka, maks 100).
        DB::transaction(function () use ($package, $items, $allowPreserve) {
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
                // Preserve HANYA dari merge chat server-side (item
                // lama dari database): snapshot harga/sumber tidak
                // diam-diam diperbarui ke harga vendor terbaru.
                // Kiriman form/AI tidak bisa memakai jalur ini
                // ($allowPreserve false di luar merge).
                $preserve = $allowPreserve && ! empty($item['_preserve']);
                $package->items()->create([
                    'vendor_price_id' => $preserve
                        ? (is_numeric($vendorId) && (int) $vendorId > 0 ? (int) $vendorId : null)
                        : $vendor?->id,
                    'category' => $preserve
                        ? (in_array($item['category'] ?? '', VendorPrice::CATEGORIES, true) ? $item['category'] : 'lainnya')
                        : ($vendor?->category
                            ?? (in_array($item['category'] ?? '', VendorPrice::CATEGORIES, true) ? $item['category'] : 'lainnya')),
                    'name' => mb_substr($preserve ? trim($item['name']) : ($vendor?->name ?? trim($item['name'])), 0, 191),
                    'unit' => $preserve
                        ? (in_array($item['unit'] ?? '', VendorPrice::UNITS, true) ? $item['unit'] : 'per_pax')
                        : ($vendor?->unit ?? (in_array($item['unit'] ?? '', VendorPrice::UNITS, true) ? $item['unit'] : 'per_pax')),
                    'unit_price' => $preserve ? max(0, (int) ($item['_unit_price'] ?? 0)) : ($vendor?->price ?? 0),
                    'capacity' => $intIn($item['capacity'] ?? null, 1, 500),
                    'occupancy' => $intIn($item['occupancy'] ?? null, 1, 20),
                    'quantity' => min(1000.0, max(0.01, $quantity)),
                    'multiplier' => $intIn($item['multiplier'] ?? 1, 1, 100) ?? 1,
                    // Snapshot nama vendor + catatan sumbernya ke
                    // item (format dibaca TourPackageItem::
                    // sourceVendorName/sourceNoteSnapshot).
                    'source_vendor' => $preserve
                        ? ($item['_source_vendor'] ?? null)
                        : ($vendor ? mb_substr(trim((string) $vendor->vendor_name)
                            .(trim((string) $vendor->source_note) !== ''
                                ? ' | sumber: '.trim((string) $vendor->source_note) : ''), 0, 255) : null),
                    'source_date' => $preserve ? ($item['_source_date'] ?? null) : $vendor?->verified_at,
                    'sort' => $idx,
                ]);
            }
        });
    }

    protected function validated(Request $request): array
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
            'margin_value' => 'nullable|numeric|min:0|max:1000000000000',
            'fee_type' => ['required', Rule::in(['percent_price', 'percent_cost', 'per_pax', 'total', 'none'])],
            'fee_value' => 'nullable|numeric|min:0|max:1000000000000',
            'dp_type' => ['required', Rule::in(['percent', 'fixed'])],
            'dp_value' => 'nullable|numeric|min:0|max:1000000000',
            'child_percent' => 'nullable|numeric|min:0|max:100',
            'single_supplement' => 'nullable|integer|min:0|max:1000000000000',
            'rounding' => 'nullable|integer|min:1|max:1000000',
            'status' => ['nullable', Rule::in(['draft', 'sent', 'deal'])],
            'items' => 'nullable|array|max:100',
            'items.*.preserve_item_id' => 'nullable|integer|min:1',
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
            if ($type === 'per_pax' && $value > 1000000000) {
                $errors[$kind.'_value'] = ucfirst($kind).' per pax maksimal Rp1 miliar.';
            }
            if ($type === 'total' && $value > 1000000000000) {
                $errors[$kind.'_value'] = ucfirst($kind).' total maksimal Rp1 triliun.';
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
