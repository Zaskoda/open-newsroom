<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Questions asked on the Ask page and the analyst's answers (one conversation = many rows).
        Schema::create('asks', function (Blueprint $t) {
            $t->id();
            $t->string('conversation', 36)->index();
            $t->text('question');
            $t->longText('answer')->nullable();
            $t->string('status', 12)->default('queued');   // queued | thinking | done | failed
            $t->longText('context')->nullable();            // exactly what the model read (shown on request)
            $t->string('model')->nullable();
            $t->float('seconds')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asks');
    }
};
