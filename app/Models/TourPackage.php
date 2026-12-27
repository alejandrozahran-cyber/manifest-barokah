<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TourPackage extends Model
{
    protected $fillable = ['title', 'destination', 'departure_city', 'customer_name', 'duration_text',
        'participants', 'foc', 'crew', 'days', 'nights', 'itinerary', 'includes', 'excludes', 'notes',
        'margin_type', 'margin_value', 'fee_type', 'fee_value', 'dp_type', 'dp_value',
        'child_percent', 'single_supplement', 'rounding', 'status', 'ai_messages', 'created_by', 'promo_image_path', 'promo_video_prompt'];
    protected $casts = ['ai_messages' => 'array'];

    public function items()
    {
        return $this->hasMany(TourPackageItem::class)->orderBy('sort')->orderBy('id');
    }

    /** Item yang menghalangi export: harga kosong, sumber kosong, basi, atau snapshot berubah. */
    public function blockingItems()
    {
        return $this->items->filter(fn ($i) => ! $i->isVerified());
    }

    /**
     * Kategori biaya yang dijanjikan satu baris Include, atau null
     * bila baris itu tidak menyebut fasilitas berbayar yang dikenal.
     * Dipakai gerbang export DAN penyaring Include hasil AI supaya
     * keduanya sepakat: fasilitas yang dijanjikan wajib ada item
     * biayanya (hotel/makan/asuransi template tidak lolos gratis).
     */
    public static function includeCategoryForLine(string $line): ?string
    {
        $text = mb_strtolower(trim($line));
        $text = preg_replace('/^[-•*·\d.)\s]+/u', '', $text) ?? $text;
        if ($text === '' || preg_match('/\b(tidak termasuk|belum termasuk|di luar paket|exclude|excluded)\b/u', $text)) {
            return null;
        }
        $map = [
            'asuransi' => '/\b(asuransi|insurance)\b/u',
            'hotel' => '/\b(hotel|resort|homestay|penginapan|villa|guest ?house|kamar)\b/u',
            'makan' => '/\b(makan|sarapan|breakfast|lunch|dinner|barbeque|barbecue|bbq|snack|lunch ?box|nasi ?box)\b/u',
            'kapal' => '/\b(kapal|ferry|feri|perahu|speed ?boat|boat)\b/u',
            'kendaraan' => '/\b(bus|kendaraan|transportasi|mobil|elf|hiace|jeep|antar[- ]?jemput)\b/u',
            'dokumentasi' => '/\b(dokumentasi|fotografer|videografer|photographer)\b/u',
            'guide' => '/\b(tour ?guide|tour ?leader|guide|pemandu)\b/u',
            'tiket' => '/\b(tiket|ticket|retribusi)\b/u',
            'lainnya' => '/\b(banner|alat snorkeling|snorkeling set|door ?prize|air mineral|perlengkapan)\b/u',
        ];
        foreach ($map as $category => $pattern) {
            if (preg_match($pattern, $text)) {
                return $category;
            }
        }

        return null;
    }

    /** @return string[] kategori yang dijanjikan teks Include */
    public static function requiredIncludeCategories(?string $includes): array
    {
        $categories = [];
        foreach (preg_split('/\R/u', (string) $includes) ?: [] as $line) {
            $category = self::includeCategoryForLine($line);
            if ($category !== null) {
                $categories[$category] = true;
            }
        }

        return array_keys($categories);
    }

    /**
     * Semua alasan export (PDF/WA) diblokir, dalam bahasa pengguna.
     * Bukan hanya item: Include yang menjanjikan hotel/makan/
     * asuransi/dll tanpa item biaya kategori itu juga memblokir.
     *
     * @return string[]
     */
    public function exportProblems(): array
    {
        $problems = [];
        if ($this->items->isEmpty()) {
            $problems[] = 'belum ada item biaya — harga belum bisa dihitung dari Harga Vendor';
        }
        foreach ($this->blockingItems() as $item) {
            $problems[] = $item->name.': '.$item->problem();
        }
        $present = $this->items->pluck('category')->unique()->all();
        foreach (self::requiredIncludeCategories($this->includes) as $category) {
            if (! in_array($category, $present, true)) {
                $problems[] = 'Include menjanjikan '.$category.' tetapi belum ada item biaya kategori '
                    .$category.' — tambah itemnya dari Harga Vendor atau hapus janjinya dari Include';
            }
        }

        return $problems;
    }

    public function canExport(): bool
    {
        return $this->exportProblems() === [];
    }
}
