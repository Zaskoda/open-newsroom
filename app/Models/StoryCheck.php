<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A story writing that failed a code check (`Services\StoryCheck`): what was wrong and how it ended. */
class StoryCheck extends Model
{
    protected $guarded = [];

    protected $casts = ['first' => 'array', 'second' => 'array', 'rejected' => 'array'];
}
