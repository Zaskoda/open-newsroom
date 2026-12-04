<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Headlines remember their language; non-English titles get an English translation (TranslateHeadlines job). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('headlines', function (Blueprint $t) {
            $t->string('language', 5)->default('en')->after('source_key');
            $t->string('title_en')->nullable()->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('headlines', fn (Blueprint $t) => $t->dropColumn(['language', 'title_en']));
    }
};
