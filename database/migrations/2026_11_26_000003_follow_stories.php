<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Followed stories (docs/fable/REPORTING.md, section 1): a story that has been on the Broadcast is followed from
 * edition to edition by one field reporter, against a record of what the audience has been told.
 *   reporter        the field reporter's id (app/Support/Cast.php), kept for the story's life
 *   aired           what was said on air: [{broadcast, edition, at, speaker, text}], oldest first
 *   last_aired_at   when it was last told
 *   quiet_editions  editions since then with nothing new (the anchor lists it for two, then it goes quiet)
 *   followed_since  its first time on air (for "Day N")
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stories', function (Blueprint $t) {
            $t->string('reporter', 32)->nullable();
            $t->json('aired')->nullable();
            $t->timestamp('last_aired_at')->nullable();
            $t->unsignedTinyInteger('quiet_editions')->default(0);
            $t->timestamp('followed_since')->nullable();
        });
        // what has already been said, from the editions made so far
        $aired = [];
        foreach (DB::table('broadcasts')->where('status', 'ready')->orderBy('id')->get() as $b) {
            foreach (json_decode($b->segments ?? '[]', true) as $seg) {
                foreach ($seg['lines'] ?? [] as $l) {
                    if (! empty($l['story_id']) && ($l['speaker'] ?? 'anchor') !== 'anchor') {
                        $aired[$l['story_id']][] = ['broadcast' => $b->id, 'edition' => $b->edition, 'at' => $b->created_at, 'speaker' => $l['name'] ?? $l['speaker'], 'text' => $l['text']];
                    }
                }
            }
        }
        foreach ($aired as $id => $list) {
            DB::table('stories')->where('id', $id)->update(['aired' => json_encode($list), 'last_aired_at' => end($list)['at'], 'followed_since' => $list[0]['at']]);
        }
    }

    public function down(): void
    {
        Schema::table('stories', fn (Blueprint $t) => $t->dropColumn(['reporter', 'aired', 'last_aired_at', 'quiet_editions', 'followed_since']));
    }
};
