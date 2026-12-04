<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // When the EVENT happened (as the reporting tells it), as opposed to when it was published or when we saw it.
    public function up(): void
    {
        Schema::table('fact_cards', fn (Blueprint $t) => $t->date('happened_on')->nullable());
        Schema::table('stories', fn (Blueprint $t) => $t->date('happened_on')->nullable());
    }

    public function down(): void
    {
        Schema::table('fact_cards', fn (Blueprint $t) => $t->dropColumn('happened_on'));
        Schema::table('stories', fn (Blueprint $t) => $t->dropColumn('happened_on'));
    }
};
