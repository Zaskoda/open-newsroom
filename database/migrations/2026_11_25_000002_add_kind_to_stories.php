<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stories', function (Blueprint $t) {
            $t->string('kind', 20)->nullable();   // the analyst's label: conflict, politics, disaster… (sports is hidden)
            $t->json('places')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stories', fn (Blueprint $t) => $t->dropColumn(['kind', 'places']));
    }
};
