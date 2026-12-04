<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LogEntry extends Model
{
    protected $guarded = [];

    protected $casts = ['severity' => 'integer'];

    public const CATEGORIES = ['conflict', 'terror', 'earthquake', 'tsunami', 'storm', 'flood', 'fire', 'volcano',
        'disaster', 'space', 'launch', 'markets_up', 'markets_down', 'crypto', 'politics', 'health', 'outage',
        'weather', 'kite', 'air', 'aircraft', 'local', 'news', 'cyber', 'internet', 'odds', 'attention', 'warning', 'travel', 'official', 'claim'];

    /** Add an entry unless one with the same ref exists. Returns the entry or null. */
    public static function add(string $ref, string $category, int $severity, string $headline, ?string $detail = null,
        ?string $place = null, ?string $source = null, ?string $url = null): ?self
    {
        if (static::where('ref', $ref)->exists()) {
            return null;
        }
        $category = in_array($category, self::CATEGORIES) ? $category : 'news';

        return static::create(['ref' => $ref, 'category' => $category, 'severity' => max(0, min(3, $severity)),
            'headline' => mb_substr($headline, 0, 250), 'detail' => $detail, 'place' => $place, 'source' => $source, 'url' => $url]);
    }
}
