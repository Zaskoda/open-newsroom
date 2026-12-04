<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The review page (piece 5, /review):
 *  - advice.status gains `rejected` (a string already: advised | done | rejected), and who reviewed a row by hand and when
 *    (`reviewed_by`, `reviewed_at`); a row done by a piece in act mode has neither.
 *  - stories.merge_record: on a story folded into another (Stories::merge), what moved and what the other story was
 *    before, so the merge can be undone (Stories::unmerge). Merges made before this column existed have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('advice', function (Blueprint $t) {
            $t->string('reviewed_by', 60)->nullable();
            $t->timestamp('reviewed_at')->nullable();
        });
        Schema::table('stories', function (Blueprint $t) {
            $t->json('merge_record')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('advice', function (Blueprint $t) {
            $t->dropColumn(['reviewed_by', 'reviewed_at']);
        });
        Schema::table('stories', function (Blueprint $t) {
            $t->dropColumn('merge_record');
        });
    }
};
