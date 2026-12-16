<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchState extends Model
{
    protected $guarded = [];

    protected $casts = [
        'state' => 'array',
    ];

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(FixtureMatch::class, 'fixture_id');
    }
}
