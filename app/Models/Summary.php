<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Summary extends Model
{
    protected $guarded = [];

    protected $casts = ['seconds' => 'float', 'meta' => 'array'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public static function latestOf(string $kind): ?self
    {
        return static::where('kind', $kind)->latest()->first();
    }
}
