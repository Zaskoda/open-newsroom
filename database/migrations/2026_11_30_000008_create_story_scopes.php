<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SCOPES AND THE STORY GRAPH (piece 4 of the plan). A story never has clear edges, but telling it coherently needs
 * edges in some reasonable place, written down, so the grouping and the model judge against stated criteria instead
 * of re-deriving the boundary every time (Spain's election: one pair called "same", a nearly identical pair "related").
 *
 *  - story_scopes: one row per story: what is inside it (event, who, where, dates, includes) and outside (excludes).
 *    Built mostly by code from the story's evidence; the model writes only event/includes/excludes; a field edited by
 *    hand is listed in `locked` and neither code nor the model overwrites it.
 *  - story_scope_changes: the readable log of how a scope came to be (created, grew, widened by a merge or a
 *    development, edited by hand). A scope never widens silently.
 *  - story_entities: the people, organisations and places of each story (from its scope): the graph's other nodes.
 *  - story_links gains `note` (one sentence: how two stories connect) and `evidence` (what it rests on).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_scopes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('story_id')->unique();
            $t->text('event')->nullable();            // one sentence: what this story is about
            $t->json('who')->nullable();              // people and organisations, most cited first
            $t->json('where')->nullable();            // places and countries, most cited first
            $t->date('from_date')->nullable();        // null = open
            $t->date('until_date')->nullable();       // null = open (still going)
            $t->json('includes')->nullable();         // short phrases: what belongs inside
            $t->json('excludes')->nullable();         // short phrases: nearby things that are NOT this story
            $t->json('terms')->nullable();            // distinctive words (Search::terms)
            $t->string('by', 60)->default('code');    // who set the event: code | the model's name | hand
            $t->json('locked')->nullable();           // fields edited by hand: never overwritten by code or the model
            $t->timestamp('built_at')->nullable();    // when code last read the evidence
            $t->timestamp('asked_at')->nullable();    // when the model last wrote event/includes/excludes
            $t->timestamp('widened_at')->nullable();  // a merge widened it (the model is asked again)
            $t->timestamps();
        });
        Schema::create('story_scope_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('story_id')->index();
            $t->string('change', 20);                 // created | grew | merge | development | model | hand
            $t->string('by', 60)->nullable();
            $t->json('detail')->nullable();
            $t->timestamps();
        });
        Schema::create('story_entities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('story_id')->index();
            $t->string('kind', 8);                    // person | org | place
            $t->string('name');
            $t->string('norm')->index();              // lower case, no accents: "Sánchez" = "sanchez"
            $t->float('weight')->default(1);
            $t->unique(['story_id', 'norm']);
        });
        Schema::table('story_links', function (Blueprint $t) {
            $t->string('note', 400)->nullable();      // one sentence: how the two connect
            $t->json('evidence')->nullable();         // what it rests on (cited facts, shared entity, mode)
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_scopes');
        Schema::dropIfExists('story_scope_changes');
        Schema::dropIfExists('story_entities');
        Schema::table('story_links', function (Blueprint $t) {
            $t->dropColumn(['note', 'evidence']);
        });
    }
};
