<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('narrations', fn (Blueprint $t) => $t->string('voice')->nullable()->after('audio_seconds'));
    }

    public function down(): void
    {
        Schema::table('narrations', fn (Blueprint $t) => $t->dropColumn('voice'));
    }
};
