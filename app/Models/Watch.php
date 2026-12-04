<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** An early-warning item. Levels: quiet (logged), heads_up (shown), urgent (shown, pushed, interrupts kiosks). */
class Watch extends Model
{
    public const LEVELS = ['quiet' => 0, 'heads_up' => 1, 'urgent' => 2];

    protected $guarded = [];

    protected $casts = ['data' => 'array', 'official' => 'boolean', 'latitude' => 'float', 'longitude' => 'float',
        'started_at' => 'datetime', 'seen_at' => 'datetime', 'ended_at' => 'datetime', 'notified_at' => 'datetime'];

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('ended_at');
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public function rank(): int
    {
        return self::LEVELS[$this->level] ?? 0;
    }
}
