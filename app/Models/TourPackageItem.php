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

    /**
     * Snapshot sumber di kolom source_vendor berformat
     * "Nama Vendor | sumber: <catatan sumber>" (skema item tidak
     * punya kolom source_note sendiri; format ini menyimpan
     * catatan sumber saat item dipilih, dibatasi panjang kolom).
     * Item lama tanpa format ini: nama vendor apa adanya.
     */
    public function sourceVendorName(): string
    {
        $parts = explode(' | sumber: ', (string) $this->source_vendor, 2);

        return trim($parts[0]);
    }

    public function sourceNoteSnapshot(): string
    {
        $parts = explode(' | sumber: ', (string) $this->source_vendor, 2);

        return isset($parts[1]) ? trim($parts[1]) : '';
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
            // Item pernah bersumber dari vendor (ada snapshot
            // sumbernya) tetapi vendornya sudah dihapus permanen
            // (FK jadi null): TIDAK boleh lolos export hanya
            // karena snapshot lama terlihat lengkap. Wajib pilih
            // ulang dari Harga Vendor yang masih ada.
            return trim((string) $this->source_vendor) !== '' && (int) $this->unit_price > 0;
        }
        $vendor = $this->vendorPrice;
        if (! $vendor) {
            return true;
        }
        $snapshotNote = $this->sourceNoteSnapshot();

        return ! $vendor->is_active
            || (int) $vendor->price !== (int) $this->unit_price
            || $vendor->name !== $this->name
            || $vendor->unit !== $this->unit
            || $vendor->category !== $this->category
            || trim((string) $vendor->vendor_name) !== $this->sourceVendorName()
            || trim((string) $vendor->source_note) === ''
            // Catatan sumber berubah sejak snapshot (snapshot boleh
            // terpotong panjang kolom: bandingkan sebagai awalan).
            || ($snapshotNote !== ''
                && mb_substr(trim((string) $vendor->source_note), 0, mb_strlen($snapshotNote)) !== $snapshotNote)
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
            return ! $this->vendor_price_id
                ? 'harga vendor sumber item ini sudah dihapus — pilih ulang dari Harga Vendor sebelum export'
                : 'harga vendor berubah sejak snapshot — perbarui item dari Harga Vendor sebelum export';
        }
        if ($this->isStale()) {
            return 'harga lama >30 hari — cek lagi ke vendor';
        }

        return null;
    }
}
