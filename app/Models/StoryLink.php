<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How two stories relate. `story_a` is always the lower id. relation: same (then merged), related (one wider situation),
 * unrelated (StoryLinks::judge), bears_on (one bears on the other, our reading from their facts, not reported) and
 * no_bearing (asked, and not shown to connect) (StoryGraph::bears). `note`: one sentence on how they connect.
 */
class StoryLink extends Model
{
    protected $guarded = [];

    protected $casts = ['evidence' => 'array'];

    public static function between(int $a, int $b): ?self
    {
        return self::where('story_a', min($a, $b))->where('story_b', max($a, $b))->first();
    }

    public static function record(int $a, int $b, string $relation, float $overlap = 0, ?string $by = null, ?string $note = null, ?array $evidence = null): self
    {
        return self::updateOrCreate(['story_a' => min($a, $b), 'story_b' => max($a, $b)],
            ['relation' => $relation, 'overlap' => $overlap, 'by' => $by] + array_filter(['note' => $note, 'evidence' => $evidence], fn ($x) => $x !== null));
    }

    /** Ids of the stories linked to this one as `related`. */
    public static function relatedTo(int $id): array
    {
        return self::where('relation', 'related')->where(fn ($q) => $q->where('story_a', $id)->orWhere('story_b', $id))->get()
            ->map(fn (self $l) => $l->story_a === $id ? $l->story_b : $l->story_a)->all();
    }
}
