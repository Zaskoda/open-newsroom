<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A measured event linked to the story about it (Services\DataFacts): matched to news, or the story it started. */
class StoryEvent extends Model
{
    protected $guarded = [];

    protected $casts = ['score' => 'float', 'significance' => 'float'];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function story()
    {
        return $this->belongsTo(Story::class);
    }
}
