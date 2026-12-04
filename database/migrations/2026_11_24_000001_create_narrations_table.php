<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One spoken line per kiosk slide (the latest), plus its MP3 in storage/app/narration.
        Schema::create('narrations', function (Blueprint $t) {
            $t->id();
            $t->string('slide')->unique();
            $t->text('text');
            $t->string('facts_hash', 40);
            $t->string('audio')->nullable();     // file name in storage/app/narration
            $t->float('audio_seconds')->nullable();
            $t->string('model')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('narrations');
    }
};
