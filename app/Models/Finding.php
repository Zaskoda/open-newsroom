<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Finding extends Model
{
    protected $guarded = [];

    protected $casts = ['data' => 'array', 'found_at' => 'datetime', 'aired_at' => 'datetime', 'score' => 'float'];
}
