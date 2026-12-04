<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use Concerns\StoresUtc;   // feeds give dates in their own time zones

    protected $guarded = [];

    protected $casts = [
        'occurred_at' => 'datetime',
        'data' => 'array',
        'latitude' => 'float',
        'longitude' => 'float',
        'magnitude' => 'float',
        'severity' => 'integer',
    ];

    public const SEVERITY_LABELS = ['info', 'minor', 'moderate', 'major'];
}
