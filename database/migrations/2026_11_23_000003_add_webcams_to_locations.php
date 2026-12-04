<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each location can have a few webcams: [{name, image, source, distance_km}] (see webcams:find). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', fn (Blueprint $t) => $t->json('webcams')->nullable()->after('timezone'));
    }

    public function down(): void
    {
        Schema::table('locations', fn (Blueprint $t) => $t->dropColumn('webcams'));
    }
};
