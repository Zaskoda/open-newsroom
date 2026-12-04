<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A question Archon took on Discord, and its answer (Services\Converse, Jobs\AnswerDiscord). */
class DiscordTurn extends Model
{
    protected $guarded = [];

    protected $casts = ['held' => 'boolean', 'listed' => 'boolean', 'unasked' => 'boolean', 'looked_up' => 'array'];
}
