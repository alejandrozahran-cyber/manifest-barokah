<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TourPackageItem extends Model
{
    protected $fillable = ['tour_package_id', 'vendor_price_id', 'category', 'name', 'unit', 'unit_price',
        'capacity', 'occupancy', 'quantity', 'multiplier', 'source_vendor', 'source_date', 'sort'];
    protected $casts = ['source_date' => 'date', 'unit_price' => 'int'];

    public function package()
    {
        return $this->belongsTo(TourPackage::class, 'tour_package_id');
    }

    public function vendorPrice()
    {
        return $this->belongsTo(VendorPrice::class);
    }

    public function isStale(): bool
    {
        return ! $this->source_date || $this->source_date->lt(now()->subDays(VendorPrice::STALE_DAYS)->startOfDay());
    }

    public function isVerified(): bool
    {
        return $this->unit_price > 0 && trim((string) $this->source_vendor) !== '' && ! $this->isStale();
    }

    public function problem(): ?string
    {
        if ($this->unit_price <= 0) {
            return 'harga belum ada — perlu cek vendor';
        }
        if (trim((string) $this->source_vendor) === '') {
            return 'sumber belum jelas — belum terverifikasi';
        }
        if ($this->isStale()) {
            return 'harga lama >30 hari — cek lagi ke vendor';
        }

        return null;
    }
}
