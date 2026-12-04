<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // the reporter's mood for the story (resources/js/components/reporter/moods.js); set when the story is written
    public function up(): void
    {
        Schema::table('stories', fn (Blueprint $t) => $t->string('mood', 16)->nullable());
    }

    public function down(): void
    {
        Schema::table('stories', fn (Blueprint $t) => $t->dropColumn('mood'));
    }
};
