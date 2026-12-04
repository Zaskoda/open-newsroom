<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyDigest extends Model
{
    protected $guarded = [];

    protected $casts = ['date' => 'date', 'meta' => 'array'];

    /** Insert or replace the entry for one day. */
    public static function put(string $date, string $kind, string $content, array $meta = []): self
    {
        return static::updateOrCreate(['date' => $date, 'kind' => $kind], ['content' => $content, 'meta' => $meta]);
    }
}
