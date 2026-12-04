<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FACTS: single, specific things established about a story, each from a named source. Not a summary: a pile of
 * separate statements with no narrative. The summary ("what we know") is written FROM these.
 * Tier says how strong the evidence is: article (we read it) > summary (the outlet's own teaser) > data (a measurement).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_facts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('story_id')->index();
            $t->foreignId('fact_card_id')->nullable()->index();   // the article reading it came from
            $t->string('text', 400);
            $t->string('claimed_by')->nullable();     // set when it rests on someone's word ("Police", "Iran's foreign ministry")
            $t->string('tier', 10)->default('article');   // article | summary | data
            $t->string('source_name')->nullable();
            $t->string('url', 1000)->nullable();
            $t->string('fingerprint', 40);            // the same fact from the same story is kept once
            $t->timestamps();
            $t->unique(['story_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_facts');
    }
};
