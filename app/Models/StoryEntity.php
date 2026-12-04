<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A person, organisation or place a story is about (from its scope: Services\Scopes). The graph's other nodes. */
class StoryEntity extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['weight' => 'float'];
}
