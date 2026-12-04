<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WikiEvent extends Model
{
    protected $guarded = [];

    protected $casts = ['date' => 'date', 'topics' => 'array', 'links' => 'array', 'sources' => 'array'];
}
