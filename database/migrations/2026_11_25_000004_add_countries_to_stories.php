<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stories', fn (Blueprint $t) => $t->json('countries')->nullable());   // map names (Gazetteer), most mentioned first
    }

    public function down(): void
    {
        Schema::table('stories', fn (Blueprint $t) => $t->dropColumn('countries'));
    }
};
