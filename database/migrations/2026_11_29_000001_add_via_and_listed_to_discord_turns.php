<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The companion on Discord with the gateway: how a question was heard (poll: by looking in a listed place; inbox: Connections'
 * gateway), so its answer goes back the same way, and whether its author is one of the owner's people (answered first,
 * never limited). `audience` may now also be `stranger` (someone not on the owner's list, outside the companion's places).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discord_turns', function (Blueprint $t) {
            $t->string('via', 6)->default('poll');
            $t->boolean('listed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('discord_turns', fn (Blueprint $t) => $t->dropColumn(['via', 'listed']));
    }
};
