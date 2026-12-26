<?php
namespace App\Support;

use App\Models\VendorPrice;
use Illuminate\Support\Facades\Http;

/**
 * AI chat pembuat paket: Gemini -> Groq -> OpenRouter (fallback berurutan).
 * Kunci hanya dari .env (config/services.php), tidak pernah di-commit.
 *
 * AKURASI: AI dilarang mengarang harga. Prompt hanya memberi daftar Harga
 * Vendor; AI memilih vendor_price_id, server yang mengambil snapshot harga
 * + sumbernya dari database. Item tanpa vendor_price_id valid menjadi
 * harga 0 / perlu cek, dan memblokir export PDF.
 */
class AiPackageAssistant
{
    /** Stacking: banyak key per provider dari *_API_KEYS (koma) + *_API_KEY tunggal. */
    public static function providers(): array
    {
        return [
            'gemini' => self::keys(config('services.ai.gemini_keys'), config('services.ai.gemini_key')),
            'groq' => self::keys(config('services.ai.groq_keys'), config('services.ai.groq_key')),
            'openrouter' => self::keys(config('services.ai.openrouter_keys'), config('services.ai.openrouter_key')),
        ];
    }

    public static function keys($plural, $single): array
    {
        $all = array_merge(is_array($plural) ? $plural : explode(',', (string) $plural), [(string) $single]);

        return array_values(array_unique(array_filter(array_map('trim', $all))));
    }

    public static function configured(): bool
    {
        return collect(self::providers())->flatten()->isNotEmpty();
    }

    public static function systemPrompt(): string
    {
        return 'Kamu Elena Travel ✈️, asisten travel Barokah Tour Indonesia yang ramah dan hangat, ahli menyusun paket wisata rombongan '
            .'(study tour, gathering, open trip, corporate): itinerary realistis soal rute dan waktu tempuh, '
            .'include/exclude, catatan. Analisis mendalam: nilai kekuatan/kelemahan paket, risiko jadwal (jarak, macet, feri/pesawat, cuaca/musim, kelelahan peserta, waktu salat/makan), risiko harga (item dominan, kursi/kamar kosong, FOC/crew, musim ramai, harga basi), peluang perbaikan yang konkret dan terukur, serta pertanyaan klarifikasi bila data kunci kurang. Beri rekomendasi prioritas, bukan daftar generik. Jawaban travel harus dalam: alasan urutan destinasi, alternatif bila hujan/ombak/penutupan, tips rombongan sekolah/kantor/keluarga, dan hal yang wajib dikonfirmasi ke vendor. Kemampuanmu: revisi paket lewat chat, saran rute/itinerary masuk akal, deteksi jadwal tidak realistis (hari >16 jam, jam mundur, tanpa makan/istirahat) dan perbaiki, saran hemat biaya tanpa turun kualitas, variasi hemat/standar/premium bila diminta, skenario jumlah peserta, peringatan harga basi/belum terverifikasi, bahasa penawaran Barokah yang hangat dan profesional. ATURAN HARGA MUTLAK: kamu DILARANG mengarang/menebak harga apa pun. '
            .'Harga hanya boleh berasal dari daftar Harga Vendor yang diberikan; pilih item dengan vendor_price_id '
            .'dari daftar itu. Jika kebutuhan tidak ada di daftar, tetap tulis itemnya dengan vendor_price_id null '
            .'agar ditandai perlu cek vendor. Jangan pernah menulis angka harga. Hitungan uang dihitung server. '
            .'Isi juga title, destination, departure_city, duration_text, participants, days, nights sesuai permintaan user dan konteks paket (participants/days/nights bilangan bulat; kosongkan/null bila benar-benar tidak diketahui, jangan mengarang jumlah peserta). '
            .'Jawab HANYA JSON valid tanpa markdown: {"reply":"...","title":"...","destination":"...","departure_city":"...","duration_text":"3H1M","participants":38,"days":3,"nights":1,"itinerary":"...","includes":"...",'
            .'"excludes":"...","notes":"...","memories":[{"category":"preference|destination|style|correction|deal_history","scope":"organization|user","content":"..."}],'
            .'"items":[{"name":"...","category":"tiket|hotel|kendaraan|kapal|makan|guide|dokumentasi|asuransi|lainnya",'
            .'"vendor_price_id":123,"unit":"per_pax|per_group|per_room_night|per_vehicle_day|per_unit","multiplier":1,"capacity":50,"occupancy":2,"quantity":1}]}. '
            .'Itinerary per hari dengan jam, format "DAY 1: ...". Includes/excludes satu baris per poin. '
            .'Pakai Memori Elena Travel ✈️ yang diberikan (preferensi, destinasi favorit, gaya penawaran, koreksi, riwayat deal) sebagai acuan, koreksi user mengalahkan kebiasaan lama. '
            .'Isi "memories" hanya bila user menyatakan preferensi/koreksi/gaya baru yang layak diingat jangka panjang, maksimal 3, singkat. '
            .'DILARANG mengusulkan memori berisi data peserta, nama pelanggan, nomor WA/telepon, email, pembayaran/rekening, password, atau API key.';
    }

    /** @return array{provider:string,data:array} */
    public static function chat(array $messages, array $packageContext, array $memories = []): array
    {
        $vendors = VendorPrice::where('is_active', true)->orderBy('category')->orderBy('name')
            ->get(['id', 'category', 'name', 'destination', 'vendor_name', 'unit', 'price', 'verified_at'])
            ->map(fn ($v) => ['id' => $v->id, 'category' => $v->category, 'name' => $v->name,
                'destination' => $v->destination, 'vendor' => $v->vendor_name, 'unit' => $v->unit,
                'price' => $v->price, 'verified_at' => $v->verified_at?->format('Y-m-d'),
                'stale' => $v->isStale()])->all();

        $context = 'Konteks paket: '.json_encode($packageContext, JSON_UNESCAPED_UNICODE)
            ."\nMemori Elena Travel ✈️ (preferensi/gaya/koreksi/riwayat deal): ".json_encode($memories, JSON_UNESCAPED_UNICODE)
            ."\nDaftar Harga Vendor (satu-satunya sumber harga): ".json_encode($vendors, JSON_UNESCAPED_UNICODE);

        $errors = [];
        foreach (self::providers() as $provider => $keys) {
            foreach ($keys as $i => $key) {
                try {
                    $text = self::call($provider, $key, $context, $messages);
                    $data = self::parseJson($text);
                    if ($data !== null) {
                        return ['provider' => $provider, 'data' => $data];
                    }
                    $errors[] = $provider.' key '.($i + 1).': jawaban bukan JSON valid';
                } catch (\Throwable $e) {
                    // Limit/error satu key: lanjut key berikutnya, lalu provider berikutnya.
                    $errors[] = $provider.' key '.($i + 1).': '.$e->getMessage();
                }
            }
        }

        throw new \RuntimeException(self::configured()
            ? 'Semua provider AI gagal ('.implode('; ', $errors).'). Coba lagi nanti.'
            : 'AI belum dikonfigurasi. Isi GEMINI_API_KEYS, GROQ_API_KEYS, atau OPENROUTER_API_KEYS (bisa banyak key dipisah koma) di .env server.');
    }

    private static function call(string $provider, string $key, string $context, array $messages): string
    {
        $system = self::systemPrompt()."\n".$context;
        if ($provider === 'gemini') {
            $model = config('services.ai.gemini_model', 'gemini-2.5-flash');
            $contents = collect($messages)->map(fn ($m) => [
                'role' => ($m['role'] ?? 'user') === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) ($m['content'] ?? '')]],
            ])->all();
            $res = Http::timeout(45)->withHeaders(['x-goog-api-key' => $key])
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => $contents,
                    'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.4],
                ]);
            $res->throw();

            return (string) $res->json('candidates.0.content.parts.0.text', '');
        }

        [$url, $model] = $provider === 'groq'
            ? ['https://api.groq.com/openai/v1/chat/completions', config('services.ai.groq_model', 'llama-3.3-70b-versatile')]
            : ['https://openrouter.ai/api/v1/chat/completions', config('services.ai.openrouter_model', 'meta-llama/llama-3.3-70b-instruct:free')];

        $res = Http::timeout(45)->withToken($key)->post($url, [
            'model' => $model,
            'temperature' => 0.4,
            'response_format' => ['type' => 'json_object'],
            'messages' => array_merge(
                [['role' => 'system', 'content' => $system]],
                collect($messages)->map(fn ($m) => ['role' => $m['role'] ?? 'user', 'content' => (string) ($m['content'] ?? '')])->all()
            ),
        ]);
        $res->throw();

        return (string) $res->json('choices.0.message.content', '');
    }


    /** Prompt gambar promosi: hanya dari data paket, tanpa harga/fasilitas karangan. */
    public static function imagePrompt(array $package): string
    {
        return 'Foto promosi wisata Indonesia yang cerah dan realistis untuk paket "'.($package['title'] ?? 'Wisata')
            .'" tujuan '.($package['destination'] ?? '').' durasi '.($package['duration_text'] ?? '')
            .'. Rombongan wisatawan Indonesia bahagia, pemandangan destinasi yang akurat, warna biru azure dan kuning, komposisi banner lebar. '
            .'DILARANG menulis harga, diskon, fasilitas, logo, atau teks apa pun di gambar.';
    }

    public static function videoPrompt(array $package): string
    {
        return "Video promosi vertikal 9:16, 15-20 detik, untuk paket \"".($package['title'] ?? 'Wisata')."\" tujuan "
            .($package['destination'] ?? '').' durasi '.($package['duration_text'] ?? '').".\n"
            ."Adegan 1 (0-4 dtk): rombongan berangkat pagi, semangat.\n"
            ."Adegan 2 (4-12 dtk): destinasi utama, aktivitas sesuai itinerary paket, wajah bahagia, gerakan kamera sinematik.\n"
            ."Adegan 3 (12-20 dtk): foto bersama saat golden hour, teks penutup hanya nama paket dan Barokah Tour Indonesia.\n"
            .'DILARANG menampilkan harga, diskon, atau fasilitas yang tidak ada di paket. Musik ceria bebas royalti.';
    }

    /**
     * Generate gambar via Gemini image model, rotasi stacking key Gemini.
     * @return array{bytes:string,mime:string}
     */
    public static function generateImage(array $package): array
    {
        $keys = self::providers()['gemini'];
        if (! $keys) {
            throw new \RuntimeException('Generate gambar butuh GEMINI_API_KEYS di .env server.');
        }
        $model = config('services.ai.gemini_image_model', 'gemini-2.5-flash-image');
        $errors = [];
        foreach ($keys as $i => $key) {
            try {
                $res = Http::timeout(90)->withHeaders(['x-goog-api-key' => $key])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                        'contents' => [['parts' => [['text' => self::imagePrompt($package)]]]],
                        'generationConfig' => ['responseModalities' => ['IMAGE']],
                    ]);
                $res->throw();
                foreach ((array) $res->json('candidates.0.content.parts', []) as $part) {
                    $data = $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null;
                    if ($data) {
                        return ['bytes' => base64_decode($data), 'mime' => $part['inlineData']['mimeType'] ?? 'image/png'];
                    }
                }
                $errors[] = 'gemini key '.($i + 1).': tidak ada gambar di jawaban';
            } catch (\Throwable $e) {
                $errors[] = 'gemini key '.($i + 1).': '.$e->getMessage();
            }
        }
        throw new \RuntimeException('Generate gambar gagal di semua key Gemini ('.implode('; ', $errors)
            .'). Model gambar mungkin tidak termasuk kuota gratis akun ini.');
    }

    private static function parseJson(string $text): ?array
    {
        $text = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($text)));
        $data = json_decode($text, true);

        return is_array($data) && isset($data['reply']) ? $data : null;
    }
}
