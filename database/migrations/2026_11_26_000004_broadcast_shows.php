<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A broadcast belongs to a show: 'news' (the main programme) or 'places' (the short reports from the Regulars,
        // made after each news edition and played after it). parent_id: the news edition a places programme follows.
        Schema::table('broadcasts', function (Blueprint $t) {
            $t->string('show', 16)->default('news')->index()->after('id');
            $t->foreignId('parent_id')->nullable()->index()->after('show');
        });
    }

    public function down(): void
    {
        Schema::table('broadcasts', fn (Blueprint $t) => $t->dropColumn(['show', 'parent_id']));
    }
};
