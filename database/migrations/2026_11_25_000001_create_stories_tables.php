<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wikipedia "Current events": hand-written world events, one row per event sentence
        Schema::create('wiki_events', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->string('category')->nullable();      // Armed conflicts and attacks, Disasters…
            $t->json('topics')->nullable();          // the topic chain, e.g. ["Russo-Ukrainian war", "Attacks in Russia…"]
            $t->text('text');
            $t->json('links')->nullable();           // wiki article titles mentioned
            $t->json('sources')->nullable();         // [{name, url}]
            $t->string('hash', 40)->unique();
            $t->foreignId('headline_id')->nullable();
            $t->timestamps();
            $t->index('date');
        });
        // Fact cards: the analyst's structured summary of ONE piece of text
        Schema::create('fact_cards', function (Blueprint $t) {
            $t->id();
            $t->string('source_type', 20);           // wiki_event | article
            $t->unsignedBigInteger('source_id');
            $t->foreignId('story_id')->nullable()->index();
            $t->text('summary');
            $t->string('when')->nullable();
            $t->json('where')->nullable();
            $t->json('who')->nullable();
            $t->json('numbers')->nullable();
            $t->json('says')->nullable();             // attributed statements: who claims what
            $t->string('confidence', 20)->nullable();
            $t->string('url', 1000)->nullable();
            $t->string('source_name')->nullable();
            $t->string('model')->nullable();
            $t->timestamps();
            $t->unique(['source_type', 'source_id']);
        });
        // Stories: one real-world event or development, built from headlines, Wikipedia events and cards
        Schema::create('stories', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->json('known')->nullable();            // "what we know" bullets, written by the analyst
            $t->string('thread')->nullable();         // the wider Wikipedia topic, e.g. "Russo-Ukrainian war"
            $t->string('status', 12)->default('developing');   // developing | steady | fading
            $t->float('importance')->default(0);
            $t->unsignedInteger('sources')->default(0);
            $t->timestamp('first_seen_at');
            $t->timestamp('last_seen_at');
            $t->timestamp('written_at')->nullable();  // when the analyst last named / summarised it
            $t->string('model')->nullable();
            $t->foreignId('merged_into')->nullable();
            $t->timestamps();
            $t->index('last_seen_at');
        });
        Schema::create('story_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('story_id')->index();
            $t->string('item_type', 20);              // headline | wiki_event
            $t->unsignedBigInteger('item_id');
            $t->string('linked_by', 12)->default('code');
            $t->timestamps();
            $t->unique(['item_type', 'item_id']);
        });
    }

    public function down(): void
    {
        foreach (['story_items', 'stories', 'fact_cards', 'wiki_events'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
