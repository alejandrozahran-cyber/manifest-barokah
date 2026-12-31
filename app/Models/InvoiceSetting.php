<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan invoice Barokah Manifest — bisa di-custom admin lewat
 * menu "Pengaturan Invoice", tersimpan satu baris dan dipakai semua invoice.
 */
class InvoiceSetting extends Model
{
    protected $fillable = [
        'company_name', 'brand_name', 'address', 'mobile', 'telephone',
        'email', 'website', 'bank_name', 'bank_account_number',
        'bank_account_name', 'terms', 'signer_name',
    ];

    public static function defaults(): array
    {
        return [
            'company_name' => 'PT BINA BAROKAH SEJAHTERA',
            'brand_name' => 'BAROKAH TOUR INDONESIA',
            // Alamat kantor Sukabumi (bukan alamat Bandung di contoh invoice lama).
            'address' => 'Jl. Bhayangkara Gotong Royong, Gg. Kencana No. 30, Sukabumi',
            'mobile' => '085930005544',
            'telephone' => '0266-230408',
            'email' => 'admbarokahtour@gmail.com',
            'website' => '', // domain lama bermasalah: kosongkan, jangan dicetak di invoice
            'bank_name' => 'BANK MANDIRI',
            'bank_account_number' => '1820001197300',
            'bank_account_name' => 'PT BINA BAROKAH SEJAHTERA',
            'terms' => "- DP minimal 30 %\n"
                ."- Pelunasan maksimal 5 (lima) hari sebelum pemberangkatan\n"
                ."- Pembatalan, uang muka hangus\n"
                ."- Kenaikan harga paket akan disesuaikan apabila ada kenaikan dari pihak terkait\n"
                .'- Harga belum termasuk pajak',
            'signer_name' => 'Syifa Indah',
        ];
    }

    /** Baris pengaturan aktif; dibuat dari default bila belum ada. */
    public static function current(): static
    {
        return static::firstOrCreate(['id' => 1], static::defaults());
    }

    /** Nomor rekening termasking untuk audit log (4 digit terakhir). */
    public static function maskAccount(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        if ($digits === '') {
            return null;
        }

        return str_repeat('*', max(0, strlen($digits) - 4)).substr($digits, -4);
    }

    /**
     * Update pengaturan + audit strict dalam satu transaksi.
     * Perubahan rekening dicatat lama/baru TERMASKING (tidak pernah
     * nomor penuh di audit log).
     */
    public function updateWithAudit(array $data, string $via = ''): static
    {
        return DB::transaction(function () use ($data, $via) {
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $before = [
                'bank_name' => $locked->bank_name,
                'bank_account_number' => self::maskAccount($locked->bank_account_number),
                'bank_account_name' => $locked->bank_account_name,
            ];
            $locked->update($data);
            $after = [
                'bank_name' => $locked->bank_name,
                'bank_account_number' => self::maskAccount($locked->bank_account_number),
                'bank_account_name' => $locked->bank_account_name,
            ];
            AuditLog::record('invoice_settings.updated',
                'Pengaturan invoice diperbarui'.$via.' (bank: '.($locked->bank_name ?: '-')
                .', rekening '.$before['bank_account_number'].' -> '
                .$after['bank_account_number'].').',
                $locked, details: ['bank_before' => $before, 'bank_after' => $after],
                strict: true);
            $this->forceFill($locked->getAttributes());

            return $locked;
        });
    }

    /** @return string[] baris-baris terms untuk ditampilkan di invoice */
    public function termLines(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $this->terms))));
    }
}
