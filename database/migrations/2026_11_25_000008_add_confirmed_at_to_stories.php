<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // null = unconfirmed (only aggregators/social talk about it); set when real reporting confirms it
        Schema::table('stories', fn (Blueprint $t) => $t->timestamp('confirmed_at')->nullable());
        DB::table('stories')->update(['confirmed_at' => DB::raw('first_seen_at')]);   // every story so far was started by outlets
    }

    public function down(): void
    {
        Schema::table('stories', fn (Blueprint $t) => $t->dropColumn('confirmed_at'));
    }
};
