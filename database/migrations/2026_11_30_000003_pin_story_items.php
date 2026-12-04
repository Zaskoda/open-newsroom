<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An item placed in a story by a judgement (a merge, a move by hand) is PINNED: the ten-minute pruning, which keeps
 * only the largest group of similar headlines, must not release it. Without this every merge was undone within
 * minutes and the duplicate story formed again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('story_items', function (Blueprint $t) {
            $t->boolean('pinned')->default(false);
        });
        // merges made before this column existed: pin everything in the stories that others were folded into
        DB::table('story_items')->whereIn('story_id', DB::table('stories')->whereNotNull('merged_into')->pluck('merged_into')->unique())->update(['pinned' => true]);
    }

    public function down(): void
    {
        Schema::table('story_items', function (Blueprint $t) {
            $t->dropColumn('pinned');
        });
    }
};
