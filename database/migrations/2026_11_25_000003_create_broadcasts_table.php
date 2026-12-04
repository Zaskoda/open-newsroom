<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcasts', function (Blueprint $t) {
            $t->id();
            $t->string('edition', 12);                 // morning | midday | evening
            $t->date('date');
            $t->string('status', 12)->default('producing');   // producing | ready | failed
            $t->json('segments')->nullable();          // [{key, title, visual, lines: [{speaker, text, audio, seconds}]}]
            $t->float('seconds')->default(0);
            $t->string('model')->nullable();
            $t->text('error')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcasts');
    }
};
