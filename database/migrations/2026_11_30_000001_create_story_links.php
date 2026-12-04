<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How two stories relate, as judged once: same (then merged), related, unrelated. One row per pair. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('story_a')->index();        // the lower id of the pair
            $t->foreignId('story_b')->index();
            $t->string('relation', 12);               // same | related | unrelated
            $t->float('overlap')->default(0);         // how much their wording had in common (0-1)
            $t->string('by')->nullable();             // the model that judged it, or "hand"
            $t->timestamps();
            $t->unique(['story_a', 'story_b']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_links');
    }
};
