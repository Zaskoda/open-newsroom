<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each source polls at its own offset within its interval, so they take turns instead of all firing at once. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', fn (Blueprint $t) => $t->unsignedInteger('phase_minutes')->default(0)->after('poll_minutes'));
    }

    public function down(): void
    {
        Schema::table('sources', fn (Blueprint $t) => $t->dropColumn('phase_minutes'));
    }
};
