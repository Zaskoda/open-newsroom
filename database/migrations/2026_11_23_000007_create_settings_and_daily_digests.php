<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // small key/value store for switches set from the admin page (e.g. system on/off)
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->json('value')->nullable();
            $t->timestamps();
        });

        // one row per day and kind:
        //   notes   Qwen's private reference notes (storylines, connections, trends) from the day's headlines
        //   public  the public daily summary, written from the last 7 days of notes + previous summaries
        Schema::create('daily_digests', function (Blueprint $t) {
            $t->id();
            $t->date('date');                   // the home location's local date
            $t->string('kind', 16);
            $t->longText('content');
            $t->json('meta')->nullable();       // inputs, timings, model
            $t->timestamps();
            $t->unique(['date', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_digests');
        Schema::dropIfExists('settings');
    }
};
