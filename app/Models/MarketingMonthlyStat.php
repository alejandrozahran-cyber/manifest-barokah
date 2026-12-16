<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketingMonthlyStat extends Model
{
    protected $fillable = ['month', 'new_followers', 'total_followers', 'notes'];

    protected $casts = ['new_followers' => 'integer', 'total_followers' => 'integer'];

    public static function forMonth(string $month): ?self
    {
        return static::where('month', $month)->first();
    }
}
