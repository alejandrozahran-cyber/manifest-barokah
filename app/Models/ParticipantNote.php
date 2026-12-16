<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParticipantNote extends Model
{
    protected $fillable = ['participant_id', 'body', 'is_important', 'author_name'];

    protected $casts = ['is_important' => 'boolean'];

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }
}
