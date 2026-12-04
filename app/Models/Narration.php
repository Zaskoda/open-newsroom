<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Narration extends Model
{
    protected $fillable = ['slide', 'text', 'facts_hash', 'audio', 'audio_seconds', 'voice', 'model'];

    /** For the kiosk: slide => {text, url, seconds, at}. */
    public static function forKiosk(): array
    {
        if (! config('engine.narration.enabled')) {
            return [];   // narration is switched off: no line is better than a stale one
        }

        return static::all()->mapWithKeys(fn ($n) => [$n->slide => [
            'text' => $n->text,
            'url' => $n->audio ? '/narration/'.$n->audio : null,
            'seconds' => $n->audio_seconds,
            'voice' => $n->voice,
            'at' => $n->updated_at->toIso8601String(),
        ]])->all();
    }
}
