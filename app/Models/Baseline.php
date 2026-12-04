<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The normal range of one measured stream (overall, or for one UTC hour of the day). */
class Baseline extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['computed_at' => 'datetime'];
}
