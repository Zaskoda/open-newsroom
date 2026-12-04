<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An analyst's finding (Support/Analysts): a reading that is unusual for its own stream, or a threshold crossed.
        Schema::create('findings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();             // one finding per condition per reading (no repeats)
            $t->string('analyst', 16)->index();      // a cast person id (bruno, noah, …)
            $t->string('stream', 40);                // what was measured
            $t->string('title');                     // short, for the screen and the cast page
            $t->text('text');                        // the spoken sentence(s): the number, what is normal, how far
            $t->string('unusual')->nullable();       // in words: "the lowest on record", "well above normal"
            $t->float('score')->default(0);          // 0..1: how unusual (the order of telling)
            $t->json('data')->nullable();            // value, unit, band, series, place, lat, lon, names, topics, confidence
            $t->timestamp('found_at')->index();
            $t->timestamp('aired_at')->nullable();
            $t->foreignId('broadcast_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('findings');
    }
};
