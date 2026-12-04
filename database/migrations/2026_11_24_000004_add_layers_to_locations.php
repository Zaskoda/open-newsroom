<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Places have a LAYER (how much you care: here | regular | favorite | noticed) and a KIND
        // (what fits: city | hub | community | outdoors | region), plus an optional hub (the city
        // a place relies on). is_home keeps meaning "the focus place", i.e. Here.
        Schema::table('locations', function (Blueprint $t) {
            $t->string('layer', 12)->default('regular')->after('is_home');
            $t->string('kind', 12)->default('city')->after('layer');
            $t->foreignId('hub_id')->nullable()->after('kind');
            $t->string('aliases')->nullable()->after('hub_id');   // extra names for news matching, comma-separated
        });
        DB::table('locations')->where('is_home', true)->update(['layer' => 'here']);
    }

    public function down(): void
    {
        Schema::table('locations', fn (Blueprint $t) => $t->dropColumn(['layer', 'kind', 'hub_id', 'aliases']));
    }
};
