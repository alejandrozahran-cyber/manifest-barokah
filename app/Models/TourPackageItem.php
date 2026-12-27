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

    /**
     * Snapshot sudah tidak sama dengan Harga Vendor saat ini
     * (harga/nama/unit/vendor/tanggal berubah, vendor dinonaktifkan,
     * atau catatan sumbernya dikosongkan). Item seperti ini TIDAK
     * boleh diam-diam ikut export dengan harga lama: tandai dan
     * blokir sampai item diperbarui dari Harga Vendor (edit paket).
     */
    public function vendorSnapshotChanged(): bool
    {
        if (! $this->vendor_price_id) {
            return false;
        }
        $vendor = $this->vendorPrice;
        if (! $vendor) {
            return true;
        }

        return ! $vendor->is_active
            || (int) $vendor->price !== (int) $this->unit_price
            || $vendor->name !== $this->name
            || $vendor->unit !== $this->unit
            || $vendor->category !== $this->category
            || trim((string) $vendor->vendor_name) !== trim((string) $this->source_vendor)
            || trim((string) $vendor->source_note) === ''
            || ($vendor->verified_at?->format('Y-m-d')) !== ($this->source_date?->format('Y-m-d'));
    }

    public function isVerified(): bool
    {
        return $this->unit_price > 0 && trim((string) $this->source_vendor) !== ''
            && ! $this->isStale() && ! $this->vendorSnapshotChanged();
    }

    public function problem(): ?string
    {
        if ($this->unit_price <= 0) {
            return 'harga belum ada — perlu cek vendor';
        }
        if (trim((string) $this->source_vendor) === '') {
            return 'sumber belum jelas — belum terverifikasi';
        }
        if ($this->vendorSnapshotChanged()) {
            return 'harga vendor berubah sejak snapshot — perbarui item dari Harga Vendor sebelum export';
        }
        if ($this->isStale()) {
            return 'harga lama >30 hari — cek lagi ke vendor';
        }

        return null;
    }
}
