<?php

namespace App\Services;

use App\Models\Advice;
use App\Models\Headline;
use App\Models\Story;
use App\Models\StoryItem;
use App\Models\StoryLink;
use Illuminate\Support\Facades\Cache;

/**
 * The review page's actions on advice (/review, piece 5). Accept does what act mode would do, through the same code
 * (DataFacts::accept, Stories::attachHeadline / release, the merge check for a pair); Reject marks the advice rejected,
 * which `Advice::note` and the pieces in act mode then respect. Both are idempotent: a row already reviewed is left as it is.
 */
class Review
{
    /** What the page may do with each piece's advice: accept (and reject), or only reject (dismiss). Anything else is read only. */
    public const ACCEPT = [
        DataFacts::PIECE => ['attach', 'start', 'update', 'merge', 'propose_pair'],
        Scopes::PIECE => ['attach', 'release', 'propose_pair'],
    ];

    public const REJECT = [
        DataFacts::PIECE => ['attach', 'start', 'update', 'merge', 'propose_pair'],
        Scopes::PIECE => ['attach', 'release', 'propose_pair', 'scope_suspect', 'bears_on'],
    ];

    public static function canAccept(Advice $a): bool
    {
        return in_array($a->action, self::ACCEPT[$a->piece] ?? [], true);
    }

    public static function canReject(Advice $a): bool
    {
        return in_array($a->action, self::REJECT[$a->piece] ?? [], true);
    }

    /** Do it now. Returns null when done (or done before), else why not; the row then stays advised. */
    public function accept(Advice $a, string $by): ?string
    {
        if ($a->status === 'done') {
            return null;
        }
        if ($a->status === 'rejected') {
            return 'it was rejected';
        }
        if (! self::canAccept($a)) {
            return 'this advice cannot be accepted here';
        }
        $why = match (true) {
            $a->action === 'propose_pair' => $this->pair($a),
            $a->piece === DataFacts::PIECE => app(DataFacts::class)->accept($a),
            $a->action === 'attach' => $this->attach($a),
            $a->action === 'release' => $this->release($a),
            default => 'this advice cannot be accepted here',
        };
        if ($why === null) {
            $a->review('done', $by);
        }

        return $why;
    }

    public function reject(Advice $a, string $by): ?string
    {
        if ($a->status === 'rejected') {
            return null;
        }
        if ($a->status === 'done') {
            return 'it was done already';
        }
        if (! self::canReject($a)) {
            return 'this advice cannot be rejected here';
        }
        if ($a->action === 'bears_on' && ($l = StoryLink::between($a->subject_id, (int) ($a->detail['with'] ?? 0))) && $l->relation === 'bears_on') {
            $l->update(['relation' => 'no_bearing', 'by' => 'hand', 'note' => trim(($l->note ?? '').' (rejected on the review page)')]);
        }
        $a->review('rejected', $by);

        return null;
    }

    /** The story a story id stands for now (a merged story's pointer is followed). */
    public static function current(?int $id): ?Story
    {
        $s = $id ? Story::find($id) : null;
        for ($i = 0; $s && $s->merged_into && $i < 8; $i++) {
            $s = Story::find($s->merged_into);
        }

        return $s;
    }

    /** Scopes, attach: the headline joins the story whose scope it is inside (Stories::build in act mode). */
    private function attach(Advice $a): ?string
    {
        $story = self::current($a->detail['story_id'] ?? null);
        if (! $story || ! Headline::find($a->subject_id)) {
            return 'the story or the headline is gone';
        }
        if ($held = StoryItem::where('item_type', 'headline')->where('item_id', $a->subject_id)->first()) {
            return $held->story_id === $story->id ? null : "the headline is in story {$held->story_id} now";
        }
        if (in_array($story->id, Cache::get('story_excluded', [])[$a->subject_id] ?? [], true)) {
            return 'the headline was released from that story: it never rejoins it';
        }
        Stories::attachHeadline($a->subject_id, $story->id, 'scope');

        return null;
    }

    /** Scopes, release: the stray leaves its story for good, and the story is told again (Scopes::run in act mode). */
    private function release(Advice $a): ?string
    {
        $item = StoryItem::where('item_type', 'headline')->where('item_id', $a->subject_id)->first();
        $story = self::current($a->detail['story_id'] ?? null);
        if (! $item || ! $story || $item->story_id !== $story->id) {
            return $item ? "the headline is in story {$item->story_id} now" : null;   // gone already: nothing left to do
        }
        if ($item->pinned) {
            return 'the headline was placed there by a merge or by hand (pinned)';
        }
        Stories::release($a->subject_id);
        $story->update(['written_at' => null]);

        return null;
    }

    /** A pair for the merge check: accepted pairs are asked first on its next run (StoryLinks::candidates). */
    private function pair(Advice $a): ?string
    {
        [$x, $y] = [self::current($a->subject_id), self::current((int) ($a->detail['with'] ?? 0))];
        if (! $x || ! $y) {
            return 'one of the stories is gone';
        }
        if ($x->id === $y->id) {
            return null;   // merged already
        }
        if ($l = StoryLink::between($x->id, $y->id)) {
            return "the pair was judged already: {$l->relation}";
        }

        return null;
    }
}
