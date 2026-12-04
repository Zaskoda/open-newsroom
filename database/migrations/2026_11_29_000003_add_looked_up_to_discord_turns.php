<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What the model asked to have looked up for a question (Services\Lookup), kept to see how well it chooses. */
    public function up(): void
    {
        Schema::table('discord_turns', function (Blueprint $t) {
            $t->json('looked_up')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('discord_turns', function (Blueprint $t) {
            $t->dropColumn('looked_up');
        });
    }
};
