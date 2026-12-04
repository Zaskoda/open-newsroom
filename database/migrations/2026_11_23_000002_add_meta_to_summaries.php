<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Situation reports keep the signals they were based on (and the market baseline for next time). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('summaries', fn (Blueprint $t) => $t->json('meta')->nullable()->after('content'));
    }

    public function down(): void
    {
        Schema::table('summaries', fn (Blueprint $t) => $t->dropColumn('meta'));
    }
};
