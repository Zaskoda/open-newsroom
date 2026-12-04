<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stories', function (Blueprint $t) {
            $t->unsignedInteger('echo')->default(0);          // aggregator entries about it (signal, not reporting)
            $t->unsignedInteger('echo_recent')->default(0);   // … in the last 3 hours
        });
    }

    public function down(): void
    {
        Schema::table('stories', fn (Blueprint $t) => $t->dropColumn(['echo', 'echo_recent']));
    }
};
