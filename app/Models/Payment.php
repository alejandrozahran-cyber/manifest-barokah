<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'participant_id', 'amount', 'paid_at', 'method', 'note',
    ];

    protected $casts = ['paid_at' => 'date'];

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }
}
