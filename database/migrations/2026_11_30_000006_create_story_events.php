<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DATA AS FACTS: a measured event (a quake, a GDACS alert…) linked to the story about it, by code (Services\DataFacts).
 * `how` = match (found the news story about it) or started (the measurement started the story itself).
 * story_facts.event_id says which measurement a data fact came from, so a revised one (M 7.4 → 7.5) replaces it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('story_id')->index();
            $t->foreignId('event_id')->index();
            $t->float('score')->default(0);          // how well the story matched (kind, place, time); 0 for a started one
            $t->float('significance')->default(0);   // the event's significance when linked (DataFacts::significance)
            $t->string('how', 8)->default('match');  // match | started
            $t->timestamps();
            $t->unique(['story_id', 'event_id']);
        });
        Schema::table('story_facts', fn (Blueprint $t) => $t->foreignId('event_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('story_facts', function (Blueprint $t) {
            $t->dropIndex(['event_id']);
            $t->dropColumn('event_id');
        });
        Schema::dropIfExists('story_events');
    }
};
