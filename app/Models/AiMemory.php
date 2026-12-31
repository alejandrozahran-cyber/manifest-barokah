<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Memori Elena Travel ✈️: preferensi paket, destinasi favorit, gaya penawaran
 * Barokah, koreksi user, riwayat paket deal. Per user atau organisasi.
 * DILARANG menyimpan data peserta, nomor WA/telepon, pembayaran, secrets
 * (disaring AiMemory::sanitize sebelum simpan).
 */
class AiMemory extends Model
{
    public const CATEGORIES = ['preference', 'destination', 'style', 'correction', 'deal_history'];

    public const SCOPES = ['user', 'organization'];

    protected $fillable = ['scope', 'user_id', 'category', 'content', 'source', 'tour_package_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tourPackage()
    {
        return $this->belongsTo(TourPackage::class);
    }

    public function categoryLabel(): string
    {
        return [
            'preference' => 'Preferensi paket',
            'destination' => 'Destinasi favorit',
            'style' => 'Gaya penawaran Barokah',
            'correction' => 'Koreksi user',
            'deal_history' => 'Riwayat paket deal',
        ][$this->category] ?? $this->category;
    }
}
