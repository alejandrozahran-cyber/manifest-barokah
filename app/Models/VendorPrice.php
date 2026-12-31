<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorPrice extends Model
{
    public const CATEGORIES = ['tiket', 'hotel', 'kendaraan', 'kapal', 'makan', 'guide', 'dokumentasi', 'asuransi', 'lainnya'];

    public const UNITS = ['per_pax', 'per_group', 'per_room_night', 'per_vehicle_day', 'per_unit'];

    public const STALE_DAYS = 30;

    protected $fillable = ['category', 'name', 'destination', 'vendor_name', 'unit', 'price', 'currency', 'source_note', 'verified_at', 'updated_by', 'is_active'];

    protected $attributes = ['currency' => 'IDR', 'is_active' => true];

    protected $casts = ['verified_at' => 'date', 'is_active' => 'boolean', 'price' => 'int'];

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isStale(): bool
    {
        return ! $this->verified_at || $this->verified_at->lt(now()->subDays(self::STALE_DAYS)->startOfDay());
    }

    /**
     * Terverifikasi hanya bila harga, vendor, DAN catatan sumbernya
     * jelas (mis. "WA vendor, untuk 38 pax"), masih segar, dan aktif.
     * source_note kosong = belum terverifikasi walau verified_at baru.
     */
    public function isVerified(): bool
    {
        return $this->is_active && $this->price > 0
            && trim((string) $this->vendor_name) !== ''
            && trim((string) $this->source_note) !== ''
            && ! $this->isStale();
    }

    public function problem(): ?string
    {
        if (! $this->is_active) {
            return 'harga vendor nonaktif';
        }
        if ($this->price <= 0) {
            return 'harga belum ada — perlu cek vendor';
        }
        if (trim((string) $this->vendor_name) === '' || trim((string) $this->source_note) === '') {
            return 'sumber/catatan sumber belum jelas — belum terverifikasi';
        }
        if ($this->isStale()) {
            return 'harga lama >30 hari — cek lagi ke vendor';
        }

        return null;
    }
}
