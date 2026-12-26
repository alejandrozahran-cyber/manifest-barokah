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
    public static function providers(): array
    {
        return [
            'gemini' => config('services.ai.gemini_key'),
            'groq' => config('services.ai.groq_key'),
            'openrouter' => config('services.ai.openrouter_key'),
        ];
    }

    public static function configured(): bool
    {
        return collect(self::providers())->filter()->isNotEmpty();
    }

    public static function systemPrompt(): string
    {
        return 'Kamu Masbro AI, asisten travel Barokah Tour Indonesia, ahli menyusun paket wisata rombongan '
            .'(study tour, gathering, open trip, corporate): itinerary realistis soal rute dan waktu tempuh, '
            .'include/exclude, catatan. Kemampuanmu: revisi paket lewat chat, saran rute/itinerary masuk akal, deteksi jadwal tidak realistis (hari >16 jam, jam mundur, tanpa makan/istirahat) dan perbaiki, saran hemat biaya tanpa turun kualitas, variasi hemat/standar/premium bila diminta, skenario jumlah peserta, peringatan harga basi/belum terverifikasi, bahasa penawaran Barokah yang hangat dan profesional. ATURAN HARGA MUTLAK: kamu DILARANG mengarang/menebak harga apa pun. '
            .'Harga hanya boleh berasal dari daftar Harga Vendor yang diberikan; pilih item dengan vendor_price_id '
            .'dari daftar itu. Jika kebutuhan tidak ada di daftar, tetap tulis itemnya dengan vendor_price_id null '
            .'agar ditandai perlu cek vendor. Jangan pernah menulis angka harga. Hitungan uang dihitung server. '
            .'Jawab HANYA JSON valid tanpa markdown: {"reply":"...","itinerary":"...","includes":"...",'
            .'"excludes":"...","notes":"...","items":[{"name":"...","category":"tiket|hotel|kendaraan|kapal|makan|guide|dokumentasi|asuransi|lainnya",'
            .'"vendor_price_id":123,"unit":"per_pax|per_group|per_room_night|per_vehicle_day|per_unit","multiplier":1,"capacity":50,"occupancy":2,"quantity":1}]}. '
            .'Itinerary per hari dengan jam, format "DAY 1: ...". Includes/excludes satu baris per poin.';
    }

    /** @return array{provider:string,data:array} */
    public static function chat(array $messages, array $packageContext): array
    {
        $vendors = VendorPrice::where('is_active', true)->orderBy('category')->orderBy('name')
            ->get(['id', 'category', 'name', 'destination', 'vendor_name', 'unit', 'price', 'verified_at'])
            ->map(fn ($v) => ['id' => $v->id, 'category' => $v->category, 'name' => $v->name,
                'destination' => $v->destination, 'vendor' => $v->vendor_name, 'unit' => $v->unit,
                'price' => $v->price, 'verified_at' => $v->verified_at?->format('Y-m-d'),
                'stale' => $v->isStale()])->all();

        $context = 'Konteks paket: '.json_encode($packageContext, JSON_UNESCAPED_UNICODE)
            ."\nDaftar Harga Vendor (satu-satunya sumber harga): ".json_encode($vendors, JSON_UNESCAPED_UNICODE);

        $errors = [];
        foreach (self::providers() as $provider => $key) {
            if (! $key) {
                continue;
            }
            try {
                $text = self::call($provider, $key, $context, $messages);
                $data = self::parseJson($text);
                if ($data !== null) {
                    return ['provider' => $provider, 'data' => $data];
                }
                $errors[] = $provider.': jawaban bukan JSON valid';
            } catch (\Throwable $e) {
                $errors[] = $provider.': '.$e->getMessage();
            }
        }

        throw new \RuntimeException(self::configured()
            ? 'Semua provider AI gagal ('.implode('; ', $errors).'). Coba lagi nanti.'
            : 'AI belum dikonfigurasi. Isi GEMINI_API_KEY, GROQ_API_KEY, atau OPENROUTER_API_KEY di .env server.');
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

    private static function parseJson(string $text): ?array
    {
        $text = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($text)));
        $data = json_decode($text, true);

        return is_array($data) && isset($data['reply']) ? $data : null;
    }
}
