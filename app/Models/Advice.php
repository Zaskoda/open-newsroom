<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What a piece of the system would do, or did (see the migration). A new piece runs in advisory mode first: it writes
 * here instead of changing anything, the owner reviews on /review, and only then is it switched to act.
 *
 * status: advised (advise mode) | done (act mode, or accepted on the review page: then `reviewed_by`/`reviewed_at`) |
 * rejected (on the review page: the same advice about the same subject is never recorded again, and a piece in act mode
 * does not do it).
 */
class Advice extends Model
{
    protected $table = 'advice';

    protected $guarded = [];

    protected $casts = ['detail' => 'array', 'reviewed_at' => 'datetime'];

    /**
     * Record one piece of advice. The same advice about the same subject, given again each run, is one row (only its
     * time moves), so a review reads what changed rather than the same line every ten minutes. Advice that was rejected
     * by hand is not recorded again; advice that was accepted by hand (done) is not advised again while it points at
     * the same target.
     */
    public static function note(string $piece, string $action, ?string $subjectType, ?int $subjectId, array $detail, bool $done = false): self
    {
        $status = $done ? 'done' : 'advised';
        $where = compact('piece', 'action') + ['subject_type' => $subjectType, 'subject_id' => $subjectId];
        if ($no = self::rejectedRow($piece, $action, $subjectType, $subjectId, $detail)) {
            return $no;
        }
        $last = self::where($where)->latest('id')->first();
        if ($last && $last->status === $status && $last->detail == $detail) {
            $last->touch();

            return $last;
        }
        if ($last && ! $done && $last->status === 'done' && $last->reviewed_at && self::target($last->detail ?? []) === self::target($detail)) {
            return $last;   // accepted on the review page: done, so not advice any more
        }

        return self::create(['piece' => $piece, 'action' => $action, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'detail' => $detail, 'status' => $status]);
    }

    /** Was this advice rejected by hand? (A piece in act mode asks before it acts.) */
    public static function rejected(string $piece, string $action, ?string $subjectType, ?int $subjectId, array $detail = []): bool
    {
        return self::rejectedRow($piece, $action, $subjectType, $subjectId, $detail) !== null;
    }

    /**
     * A rejection of the same piece + action + subject. When both name a target (the story a headline would join, the
     * other story of a pair), the targets must agree: rejecting "attach this headline to story A" says nothing about B.
     */
    private static function rejectedRow(string $piece, string $action, ?string $subjectType, ?int $subjectId, array $detail): ?self
    {
        $target = self::target($detail);

        return self::where(compact('piece', 'action') + ['subject_type' => $subjectType, 'subject_id' => $subjectId, 'status' => 'rejected'])
            ->latest('id')->get()->first(fn (self $a) => $target === null || ($t = self::target($a->detail ?? [])) === null || $t === $target);
    }

    /** What the advice points at besides its subject: the story to join or leave, the other story of a pair. */
    public static function target(array $detail): ?int
    {
        $t = $detail['with'] ?? $detail['into'] ?? $detail['story_id'] ?? null;

        return $t === null ? null : (int) $t;
    }

    public function review(string $status, string $by): void
    {
        $this->update(['status' => $status, 'reviewed_by' => mb_substr($by, 0, 60), 'reviewed_at' => now()]);
    }
}
