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

    /** Item yang menghalangi export: harga kosong, sumber kosong, atau sumber >30 hari. */
    public function blockingItems()
    {
        return $this->items->filter(fn ($i) => ! $i->isVerified());
    }

    public function canExport(): bool
    {
        return $this->items->isNotEmpty() && $this->blockingItems()->isEmpty();
    }
}
