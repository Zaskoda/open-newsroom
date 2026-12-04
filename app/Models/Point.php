<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Something with a position that stays put (a buoy, an airport, a mesh node…). Things that happen are Events. */
class Point extends Model
{
    protected $guarded = [];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'data' => 'array', 'seen_at' => 'datetime', 'status' => 'integer'];
}
