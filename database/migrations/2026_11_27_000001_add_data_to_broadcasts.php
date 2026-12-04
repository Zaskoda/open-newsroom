<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shows (config/shows.php) keep a little memory per broadcast: On the Hour's `said` keys (never the same item two
 * hours running), The Rounds' open line (never the same two editions running), The Long Way Round's places.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('broadcasts', function (Blueprint $t) {
            $t->json('data')->nullable()->after('segments');
        });
    }

    public function down(): void
    {
        Schema::table('broadcasts', fn (Blueprint $t) => $t->dropColumn('data'));
    }
};
