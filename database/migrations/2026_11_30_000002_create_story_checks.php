<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the code checks found in a story the analyst wrote, and what was done about it. One row per writing that had a problem. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('story_id')->index();
            $t->string('outcome', 12);                // fixed | flagged | kept_old
            $t->json('first');                        // problems in the first answer
            $t->json('second')->nullable();           // problems left after the retry
            $t->json('rejected')->nullable();         // the answer that was not used (kept_old), for review
            $t->string('model')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_checks');
    }
};
