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

    /**
     * Soft-delete tanpa kolom deleted_at (skema live tidak diubah):
     * paket berstatus 'deleted' disembunyikan dari semua query &
     * route-model binding, datanya tetap ada untuk audit/restore
     * manual. Status tidak bisa diisi 'deleted' lewat form
     * (whitelist draft/sent/deal), hanya lewat destroy().
     */
    protected static function booted(): void
    {
        static::addGlobalScope('notDeleted', function ($query) {
            $query->where(function ($q) {
                $q->where('status', '!=', 'deleted')->orWhereNull('status');
            });
        });
    }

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
     * Semua kategori biaya yang dijanjikan satu baris teks
     * (Include maupun Itinerary), termasuk sinonim lapangan:
     * menginap, konsumsi, HTM, tol/parkir, transport PP,
     * snorkeling, dll. Satu baris bisa menjanjikan beberapa
     * kategori sekaligus ("Bus, tol, HTM") — semuanya wajib ada
     * item biayanya. Baris negasi ("tidak termasuk", "biaya
     * sendiri", "di luar paket") bukan janji.
     *
     * @return string[]
     */
    public static function includeCategoriesForLine(string $line): array
    {
        $text = mb_strtolower(trim($line));
        $text = preg_replace('/^[-•*·\d.)\s]+/u', '', $text) ?? $text;
        if ($text === '' || preg_match('/\b(tidak termasuk|belum termasuk|di luar paket|di luar program|exclude|excluded|biaya sendiri|masing-masing|makan bebas|bebas makan)\b/u', $text)) {
            return [];
        }
        $map = [
            'asuransi' => '/\b(asuransi|insurance)\b/u',
            'hotel' => '/\b(hotel|resort|homestay|penginapan|menginap|akomodasi|villa|guest ?house|kamar|inap)\b/u',
            'makan' => '/\b(makan|konsumsi|sarapan|breakfast|lunch|dinner|barbeque|barbecue|bbq|snack|lunch ?box|nasi ?box|coffee ?break|prasmanan)\b/u',
            'kapal' => '/\b(kapal|ferry|feri|perahu|speed ?boat|boat|penyeberangan)\b/u',
            'kendaraan' => '/\b(bus|kendaraan|transportasi|transport|mobil|elf|hiace|jeep|shuttle|antar[- ]?jemput)\b/u',
            'dokumentasi' => '/\b(dokumentasi|fotografer|videografer|photographer)\b/u',
            'guide' => '/\b(tour ?guide|tour ?leader|guide|pemandu)\b/u',
            'tiket' => '/\b(tiket|ticket|retribusi|htm|tiket masuk|wahana|rafting)\b/u',
            'lainnya' => '/\b(banner|spanduk|snorkeling|snorkel|door ?prize|air mineral|perlengkapan|tol|parkir|bbm|bahan bakar|p3k|life ?jacket|pelampung)\b/u',
        ];
        $found = [];
        foreach ($map as $category => $pattern) {
            if (preg_match($pattern, $text)) {
                $found[] = $category;
            }
        }

        return $found;
    }

    /** Kategori pertama yang dijanjikan satu baris Include, atau null. */
    public static function includeCategoryForLine(string $line): ?string
    {
        return self::includeCategoriesForLine($line)[0] ?? null;
    }

    /** @return string[] kategori yang dijanjikan teks (per baris) */
    public static function requiredCategoriesForText(?string $text): array
    {
        $categories = [];
        foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
            foreach (self::includeCategoriesForLine($line) as $category) {
                $categories[$category] = true;
            }
        }

        return array_keys($categories);
    }

    /** @return string[] kategori yang dijanjikan teks Include */
    public static function requiredIncludeCategories(?string $includes): array
    {
        return self::requiredCategoriesForText($includes);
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
        if ((int) $this->nights === 0 && $this->items->contains('unit', 'per_room_night')) {
            $problems[] = 'Ada harga kamar per malam. Isi durasi menginap atau hapus item kamar sebelum ekspor.';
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
        // Janji di Itinerary sama mengikatnya di mata pelanggan:
        // "sarapan", "check in resort", "snorkeling" di jadwal
        // tanpa item biayanya juga memblokir export.
        foreach (self::requiredCategoriesForText($this->itinerary) as $category) {
            if (! in_array($category, $present, true)
                && ! in_array($category, self::requiredIncludeCategories($this->includes), true)) {
                $problems[] = 'Itinerary menjanjikan '.$category.' tetapi belum ada item biaya kategori '
                    .$category.' — tambah itemnya dari Harga Vendor atau ubah itinerary-nya';
            }
        }

        return $problems;
    }

    public function canExport(): bool
    {
        return $this->exportProblems() === [];
    }
}
