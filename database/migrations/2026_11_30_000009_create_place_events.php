<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * THE PLACES BATCH (docs/SHOWS.md "What a place report contains"; docs/SOURCES.md, "Per place"):
 *  - place_events: what is coming up at a place (recurring festivals, fairs, marathons…), from Wikidata and the
 *    Wikivoyage guide. `starts_on` when a date is known (a dated edition, a fixed day in the year), else `month`
 *    ("usually in March", from the last edition or the guide). Rebuilt per place and source on each fetch.
 *  - locations.wikidata: the place's Wikidata item. Resolved once by name and country and kept; set it by hand to
 *    override a wrong match (or to "-" for none).
 *  - headlines.location_id: which place a per-place search feed (Google News for one place) was about, so the place's
 *    report can pick its own local news without guessing from the title.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('location_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->date('starts_on')->nullable();
            $t->unsignedTinyInteger('month')->nullable();   // 1–12 when only the month is known
            $t->string('source', 20);                       // wikidata | wikivoyage
            $t->string('url')->nullable();
            $t->json('data')->nullable();                   // qid, how the date was found, the guide's note
            $t->timestamps();
            $t->index(['location_id', 'starts_on']);
        });
        Schema::table('locations', fn (Blueprint $t) => $t->string('wikidata', 20)->nullable());
        Schema::table('headlines', function (Blueprint $t) {
            $t->foreignId('location_id')->nullable();
            $t->index(['location_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_events');
        Schema::table('locations', fn (Blueprint $t) => $t->dropColumn('wikidata'));
        Schema::table('headlines', function (Blueprint $t) {
            $t->dropIndex(['location_id', 'published_at']);
            $t->dropColumn('location_id');
        });
    }
};
