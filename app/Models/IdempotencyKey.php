<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kunci idempotency API: respons mutasi pertama disimpan untuk replay aman. */
class IdempotencyKey extends Model
{
    protected $fillable = [
        'user_id', 'scope', 'key', 'request_hash', 'response_status', 'response_body',
    ];

    protected $casts = ['response_status' => 'integer'];
}
