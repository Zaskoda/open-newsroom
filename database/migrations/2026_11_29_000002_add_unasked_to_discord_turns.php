<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A turn the companion was not asked for: something said in one of its channels that it may, rarely, add to (Converse::take). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discord_turns', function (Blueprint $t) {
            $t->boolean('unasked')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('discord_turns', function (Blueprint $t) {
            $t->dropColumn('unasked');
        });
    }
};
