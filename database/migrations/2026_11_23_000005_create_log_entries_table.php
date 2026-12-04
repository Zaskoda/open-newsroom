<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The situation log (second kiosk, /kiosk/log): one pithy line per thing we learned.
 *   category  picks the icon (conflict, earthquake, storm, markets, weather, …)
 *   severity  0 routine · 1 notable · 2 important · 3 critical  (picks the colour)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_entries', function (Blueprint $t) {
            $t->id();
            $t->string('ref')->unique();            // stable key, so the same thing is never logged twice
            $t->string('category', 32);
            $t->unsignedTinyInteger('severity')->default(0);
            $t->string('headline');                 // pithy, ~10 words
            $t->text('detail')->nullable();         // one sentence of context
            $t->string('place')->nullable();
            $t->string('source')->nullable();       // e.g. "Qwen · situation report", "weather"
            $t->string('url')->nullable();
            $t->timestamps();
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_entries');
    }
};
