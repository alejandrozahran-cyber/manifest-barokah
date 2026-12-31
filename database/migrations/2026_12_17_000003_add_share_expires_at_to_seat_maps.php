<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Masa berlaku link publik denah duduk: 30 hari sejak token dibuat /
 * diperbarui. Link lama yang belum punya expiry diberi masa berlaku
 * dari updated_at + 30 hari, dengan masa tenggang minimal 7 hari sejak
 * migrasi ini jalan supaya link yang sedang dibagikan tidak langsung mati.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('seat_maps') && ! Schema::hasColumn('seat_maps', 'share_expires_at')) {
            Schema::table('seat_maps', function (Blueprint $table) {
                $table->timestamp('share_expires_at')->nullable();
            });
        }
        if (Schema::hasTable('seat_maps')) {
            $grace = now()->addDays(7);
            DB::table('seat_maps')->whereNotNull('share_token')->whereNull('share_expires_at')
                ->orderBy('id')->each(function ($row) use ($grace) {
                    $fromUpdated = $row->updated_at
                        ? Carbon::parse($row->updated_at)->addDays(30)
                        : $grace;
                    DB::table('seat_maps')->where('id', $row->id)->update([
                        'share_expires_at' => $fromUpdated->greaterThan($grace) ? $fromUpdated : $grace,
                    ]);
                });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('seat_maps') && Schema::hasColumn('seat_maps', 'share_expires_at')) {
            Schema::table('seat_maps', function (Blueprint $table) {
                $table->dropColumn('share_expires_at');
            });
        }
    }
};
